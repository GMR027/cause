<?php

declare(strict_types=1);

namespace Cauce\Repositories;

use Cauce\Config\Database;
use Cauce\Services\CurrencyService;
use PDO;

final class RecurringExpenseRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allForUser(int $userId, bool $onlyActive = true): array
    {
        $sql = 'SELECT r.*, s.nombre AS subcategoria, d.nombre AS deuda_nombre,
                       t.nombre AS tarjeta_nombre, t.banco AS tarjeta_banco,
                       t.ultimos4 AS tarjeta_ultimos4, t.moneda AS tarjeta_moneda
                FROM gastos_recurrentes r
                LEFT JOIN subcategorias s ON s.id = r.subcategoria_id
                LEFT JOIN deudas d ON d.id = r.deuda_id
                LEFT JOIN deudas t ON t.id = r.tarjeta_id
                WHERE r.user_id = ?';
        $params = [$userId];

        if ($onlyActive) {
            $sql .= ' AND r.activo = 1';
        }

        $sql .= ' ORDER BY r.proxima_ejecucion ASC, r.id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM gastos_recurrentes WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function dueForUser(int $userId, string $nowUtc): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM gastos_recurrentes
             WHERE user_id = ? AND activo = 1 AND proxima_ejecucion <= ?
             ORDER BY proxima_ejecucion ASC, id ASC'
        );
        $stmt->execute([$userId, $nowUtc]);

        return $stmt->fetchAll();
    }

    /**
     * Recurrentes activos (sin recordatorios de deuda) que se cobrarán antes
     * de que termine el período.
     *
     * @return list<array<string, mixed>>
     */
    public function dueInPeriod(int $userId, string $periodoFin): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM gastos_recurrentes
             WHERE user_id = ? AND activo = 1 AND deuda_id IS NULL AND proxima_ejecucion <= ?
             ORDER BY proxima_ejecucion ASC, id ASC'
        );
        $stmt->execute([$userId, $periodoFin]);

        return $stmt->fetchAll();
    }

    /**
     * Manda los cobros del recurrente a «no controlado» hasta esa fecha (UTC).
     */
    public function setNoControladoHasta(int $id, int $userId, ?string $hastaUtc): void
    {
        $stmt = $this->db->prepare(
            'UPDATE gastos_recurrentes SET no_controlado_hasta = ?, updated_at = NOW()
             WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$hastaUtc, $id, $userId]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lockForUpdate(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM gastos_recurrentes WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function create(
        int $userId,
        string $nombre,
        int $montoCentavos,
        string $moneda,
        bool $variable,
        string $parte,
        ?int $subcategoriaId,
        string $recurrencia,
        string $proximaEjecucionUtc,
        ?int $deudaId = null,
        ?int $tarjetaId = null
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO gastos_recurrentes
                (user_id, nombre, monto_centavos, monto_principal_centavos, moneda, monto_variable,
                 parte_metodo, subcategoria_id, deuda_id, tarjeta_id, recurrencia, proxima_ejecucion,
                 activo, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())'
        );

        $stmt->execute([
            $userId,
            $nombre,
            $montoCentavos,
            (new CurrencyService())->toPrincipalForUserId($userId, $montoCentavos, $moneda, gmdate('Y-m-d')),
            $moneda,
            $variable ? 1 : 0,
            $parte,
            $subcategoriaId,
            $deudaId,
            $tarjetaId,
            $recurrencia,
            $proximaEjecucionUtc,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function update(
        int $id,
        int $userId,
        string $nombre,
        int $montoCentavos,
        bool $variable,
        string $parte,
        ?int $subcategoriaId,
        string $recurrencia,
        string $proximaEjecucionUtc,
        ?int $tarjetaId = null
    ): void {
        $existing = $this->findForUser($id, $userId);
        $currency = (string) ($existing['moneda'] ?? 'MXN');
        $stmt = $this->db->prepare(
            'UPDATE gastos_recurrentes SET
                nombre = ?, monto_centavos = ?, monto_principal_centavos = ?, monto_variable = ?,
                parte_metodo = ?, subcategoria_id = ?, tarjeta_id = ?, recurrencia = ?, proxima_ejecucion = ?,
                updated_at = NOW()
             WHERE id = ? AND user_id = ?'
        );

        $stmt->execute([
            mb_substr($nombre, 0, 120),
            $montoCentavos,
            (new CurrencyService())->toPrincipalForUserId($userId, $montoCentavos, $currency, gmdate('Y-m-d')),
            $variable ? 1 : 0,
            $parte,
            $subcategoriaId,
            $tarjetaId,
            $recurrencia,
            $proximaEjecucionUtc,
            $id,
            $userId,
        ]);
    }

    public function deactivate(int $id, int $userId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE gastos_recurrentes SET activo = 0, updated_at = NOW() WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$id, $userId]);
    }

    /**
     * Marca un recurrente como suscripción y guarda sus datos de seguimiento.
     */
    public function setSubscription(
        int $id,
        int $userId,
        ?string $provider,
        ?string $trialUntil,
        ?int $reminderDays,
        ?string $notes
    ): void {
        $stmt = $this->db->prepare(
            'UPDATE gastos_recurrentes SET es_suscripcion = 1, proveedor = ?, prueba_hasta = ?,
                recordatorio_dias = ?, notas = ?, updated_at = NOW()
             WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$provider, $trialUntil, $reminderDays, $notes, $id, $userId]);
    }

    /**
     * Cancela una suscripción: deja de cobrarse y queda en el historial.
     */
    public function cancelSubscription(int $id, int $userId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE gastos_recurrentes SET activo = 0, es_suscripcion = 1, cancelada_at = UTC_TIMESTAMP(), updated_at = NOW()
             WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$id, $userId]);
    }

    public function reactivateSubscription(int $id, int $userId, string $nextUtc): void
    {
        $stmt = $this->db->prepare(
            'UPDATE gastos_recurrentes SET activo = 1, cancelada_at = NULL, proxima_ejecucion = ?, updated_at = NOW()
             WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([$nextUtc, $id, $userId]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function cancelledSubscriptions(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM gastos_recurrentes
             WHERE user_id = ? AND es_suscripcion = 1 AND activo = 0 AND cancelada_at IS NOT NULL
             ORDER BY cancelada_at DESC, id DESC'
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    public function advance(int $id, string $nextUtc): void
    {
        $stmt = $this->db->prepare(
            'UPDATE gastos_recurrentes SET proxima_ejecucion = ?, updated_at = NOW() WHERE id = ?'
        );
        $stmt->execute([$nextUtc, $id]);
    }
}
