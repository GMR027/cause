<?php

declare(strict_types=1);

namespace Cauce\Repositories;

use Cauce\Config\Database;
use Cauce\Services\CurrencyService;
use PDO;

/**
 * Persistencia de tarjetas de crédito.
 *
 * Una tarjeta es una fila de `deudas` con origen `tarjeta`. El saldo actual
 * es su consumo y se mantiene con los cargos de gastos y los pagos.
 */
final class CreditCardRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allForUser(int $userId, bool $includeArchived = true): array
    {
        $sql = "SELECT d.*,
                    (SELECT COUNT(*) FROM gastos g
                     WHERE g.user_id = d.user_id AND g.tarjeta_id = d.id) AS gastos_count,
                    (SELECT COUNT(*) FROM gastos_recurrentes r
                     WHERE r.user_id = d.user_id AND r.tarjeta_id = d.id AND r.activo = 1) AS recurrentes_activos
                FROM deudas d
                WHERE d.user_id = ? AND d.origen = 'tarjeta'";

        if (!$includeArchived) {
            $sql .= ' AND d.archivada_at IS NULL';
        }

        $sql .= ' ORDER BY d.archivada_at IS NOT NULL ASC, d.activa DESC, d.nombre ASC, d.id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM deudas WHERE id = ? AND user_id = ? AND origen = 'tarjeta' LIMIT 1"
        );
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Bloquea la tarjeta para aplicar o revertir un cargo sin carreras.
     *
     * @return array<string, mixed>|null
     */
    public function lockForUser(int $id, int $userId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM deudas WHERE id = ? AND user_id = ? AND origen = 'tarjeta' FOR UPDATE"
        );
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $userId = (int) $data['user_id'];
        $currency = (string) $data['moneda'];
        $balance = max(0, (int) $data['saldo_actual_centavos']);
        $total = max($balance, (int) ($data['monto_total_centavos'] ?? $balance));
        $today = gmdate('Y-m-d');
        $converter = new CurrencyService();
        $minimum = $data['pago_minimo_centavos'] !== null ? (int) $data['pago_minimo_centavos'] : null;

        $stmt = $this->db->prepare(
            "INSERT INTO deudas
                (user_id, nombre, monto_total_centavos, saldo_actual_centavos,
                 monto_total_principal_centavos, saldo_actual_principal_centavos,
                 moneda, origen, banco, marca, ultimos4, titular,
                 limite_credito_centavos, gat, dia_corte, dia_pago, notas, color_plastico,
                 tasa_interes, pago_minimo_centavos, pago_minimo_principal_centavos,
                 fecha_limite, activa, archivada_at, created_at, updated_at)
             VALUES
                (:user_id, :nombre, :total, :saldo, :total_principal, :saldo_principal,
                 :moneda, 'tarjeta', :banco, :marca, :ultimos4, :titular,
                 :limite, :gat, :corte, :pago, :notas, :color,
                 :tasa, :minimo, :minimo_principal,
                 :fecha_limite, :activa, NULL, NOW(), NOW())"
        );

        $stmt->execute([
            ':user_id' => $userId,
            ':nombre' => $data['nombre'],
            ':total' => $total,
            ':saldo' => $balance,
            ':total_principal' => $converter->toPrincipalForUserId($userId, $total, $currency, $today),
            ':saldo_principal' => $converter->toPrincipalForUserId($userId, $balance, $currency, $today),
            ':moneda' => $currency,
            ':banco' => $data['banco'] ?? null,
            ':marca' => $data['marca'] ?? null,
            ':ultimos4' => $data['ultimos4'] ?? null,
            ':titular' => $data['titular'] ?? null,
            ':limite' => $data['limite_credito_centavos'] ?? null,
            ':gat' => $data['gat'] ?? null,
            ':corte' => $data['dia_corte'] ?? null,
            ':pago' => $data['dia_pago'] ?? null,
            ':notas' => $data['notas'] ?? null,
            ':color' => $data['color_plastico'] ?? null,
            ':tasa' => $data['tasa_interes'] ?? null,
            ':minimo' => $minimum,
            ':minimo_principal' => $minimum !== null
                ? $converter->toPrincipalForUserId($userId, $minimum, $currency, $today)
                : null,
            ':fecha_limite' => $data['fecha_limite'] ?? null,
            ':activa' => $balance > 0 ? 1 : 0,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, int $userId, array $data): void
    {
        $currency = (string) $data['moneda'];
        $today = gmdate('Y-m-d');
        $converter = new CurrencyService();
        $minimum = $data['pago_minimo_centavos'] !== null ? (int) $data['pago_minimo_centavos'] : null;
        $balance = max(0, (int) $data['saldo_actual_centavos']);
        $total = max($balance, (int) ($data['monto_total_centavos'] ?? $balance));

        $stmt = $this->db->prepare(
            'UPDATE deudas SET
                nombre = ?, moneda = ?, banco = ?, marca = ?, ultimos4 = ?, titular = ?,
                limite_credito_centavos = ?, gat = ?, dia_corte = ?, dia_pago = ?, notas = ?,
                color_plastico = ?,
                monto_total_centavos = ?, saldo_actual_centavos = ?,
                monto_total_principal_centavos = ?, saldo_actual_principal_centavos = ?,
                activa = ?,
                tasa_interes = ?, pago_minimo_centavos = ?, pago_minimo_principal_centavos = ?,
                fecha_limite = ?, updated_at = NOW()
             WHERE id = ? AND user_id = ? AND origen = \'tarjeta\''
        );

        $stmt->execute([
            $data['nombre'],
            $currency,
            $data['banco'] ?? null,
            $data['marca'] ?? null,
            $data['ultimos4'] ?? null,
            $data['titular'] ?? null,
            $data['limite_credito_centavos'] ?? null,
            $data['gat'] ?? null,
            $data['dia_corte'] ?? null,
            $data['dia_pago'] ?? null,
            $data['notas'] ?? null,
            $data['color_plastico'] ?? null,
            $total,
            $balance,
            $converter->toPrincipalForUserId($userId, $total, $currency, $today),
            $converter->toPrincipalForUserId($userId, $balance, $currency, $today),
            $balance > 0 ? 1 : 0,
            $data['tasa_interes'] ?? null,
            $minimum,
            $minimum !== null ? $converter->toPrincipalForUserId($userId, $minimum, $currency, $today) : null,
            $data['fecha_limite'] ?? null,
            $id,
            $userId,
        ]);
    }

    public function archive(int $id, int $userId): void
    {
        $this->db->prepare(
            'UPDATE deudas SET archivada_at = NOW(), updated_at = NOW()
             WHERE id = ? AND user_id = ? AND origen = \'tarjeta\' AND archivada_at IS NULL'
        )->execute([$id, $userId]);
    }

    public function unarchive(int $id, int $userId): void
    {
        $this->db->prepare(
            'UPDATE deudas SET archivada_at = NULL, updated_at = NOW()
             WHERE id = ? AND user_id = ? AND origen = \'tarjeta\''
        )->execute([$id, $userId]);
    }

    public function delete(int $id, int $userId): void
    {
        $this->db->prepare(
            "DELETE FROM deudas WHERE id = ? AND user_id = ? AND origen = 'tarjeta'"
        )->execute([$id, $userId]);
    }

    /**
     * Suma a la tarjeta el cargo de un gasto.
     */
    public function applyCharge(int $id, int $userId, int $amount, int $principalAmount): void
    {
        $stmt = $this->db->prepare(
            'UPDATE deudas SET
                monto_total_centavos = monto_total_centavos + ?,
                saldo_actual_centavos = saldo_actual_centavos + ?,
                monto_total_principal_centavos = COALESCE(monto_total_principal_centavos, 0) + ?,
                saldo_actual_principal_centavos = COALESCE(saldo_actual_principal_centavos, 0) + ?,
                activa = 1, updated_at = NOW()
             WHERE id = ? AND user_id = ? AND origen = \'tarjeta\''
        );
        $stmt->execute([$amount, $amount, $principalAmount, $principalAmount, $id, $userId]);
    }

    /**
     * Revierte el cargo exacto que había generado un gasto.
     */
    public function revertCharge(int $id, int $userId, int $amount, int $principalAmount): void
    {
        $stmt = $this->db->prepare(
            'UPDATE deudas SET
                monto_total_centavos = GREATEST(0, monto_total_centavos - ?),
                saldo_actual_centavos = GREATEST(0, saldo_actual_centavos - ?),
                monto_total_principal_centavos = GREATEST(0, COALESCE(monto_total_principal_centavos, 0) - ?),
                saldo_actual_principal_centavos = GREATEST(0, COALESCE(saldo_actual_principal_centavos, 0) - ?),
                activa = CASE WHEN saldo_actual_centavos > 0 THEN 1 ELSE 0 END,
                updated_at = NOW()
             WHERE id = ? AND user_id = ? AND origen = \'tarjeta\''
        );
        $stmt->execute([$amount, $amount, $principalAmount, $principalAmount, $id, $userId]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function chargesForCard(
        int $cardId,
        int $userId,
        ?string $inicio = null,
        ?string $fin = null,
        int $limit = 200
    ): array {
        $where = ['g.user_id = ?', 'g.tarjeta_id = ?'];
        $params = [$userId, $cardId];

        if ($inicio !== null && $fin !== null) {
            $where[] = 'g.periodo_inicio = ? AND g.periodo_fin = ?';
            $params[] = $inicio;
            $params[] = $fin;
        }

        $limit = max(1, min(500, $limit));
        $stmt = $this->db->prepare(
            'SELECT g.*, r.nombre AS recurrente_nombre
             FROM gastos g
             LEFT JOIN gastos_recurrentes r ON r.id = g.gasto_recurrente_id
             WHERE ' . implode(' AND ', $where) . "
             ORDER BY g.fecha DESC, g.id DESC
             LIMIT {$limit}"
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Desglose de cargos por categoría y subcategoría.
     *
     * @return list<array<string, mixed>>
     */
    public function breakdownForCard(
        int $cardId,
        int $userId,
        ?string $inicio = null,
        ?string $fin = null
    ): array {
        $where = ['g.user_id = ?', 'g.tarjeta_id = ?'];
        $params = [$userId, $cardId];

        if ($inicio !== null && $fin !== null) {
            $where[] = 'g.periodo_inicio = ? AND g.periodo_fin = ?';
            $params[] = $inicio;
            $params[] = $fin;
        }

        $stmt = $this->db->prepare(
            'SELECT g.parte_metodo,
                    COALESCE(NULLIF(g.subcategoria_nombre, \'\'), g.parte_metodo) AS subcategoria,
                    COUNT(*) AS movimientos,
                    COALESCE(SUM(COALESCE(g.tarjeta_monto_principal_centavos, g.monto_principal_centavos, g.monto_centavos)), 0) AS total_principal_centavos,
                    COALESCE(SUM(COALESCE(g.tarjeta_monto_centavos, g.monto_centavos)), 0) AS total_centavos
             FROM gastos g
             WHERE ' . implode(' AND ', $where) . '
             GROUP BY g.parte_metodo, subcategoria
             ORDER BY total_principal_centavos DESC, g.parte_metodo ASC'
        );
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recurringForCard(int $cardId, int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, s.nombre AS subcategoria
             FROM gastos_recurrentes r
             LEFT JOIN subcategorias s ON s.id = r.subcategoria_id
             WHERE r.user_id = ? AND r.tarjeta_id = ?
             ORDER BY r.activo DESC, r.proxima_ejecucion ASC, r.id ASC'
        );
        $stmt->execute([$userId, $cardId]);

        return $stmt->fetchAll();
    }

    public function hasChargesOrPayments(int $cardId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT
                (SELECT COUNT(*) FROM gastos WHERE user_id = ? AND tarjeta_id = ?) +
                (SELECT COUNT(*) FROM pagos_deuda WHERE user_id = ? AND deuda_id = ?)'
        );
        $stmt->execute([$userId, $cardId, $userId, $cardId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function countActiveRecurring(int $cardId, int $userId): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM gastos_recurrentes
             WHERE user_id = ? AND tarjeta_id = ? AND activo = 1'
        );
        $stmt->execute([$userId, $cardId]);

        return (int) $stmt->fetchColumn();
    }

    public function deactivateRecurring(int $cardId, int $userId): void
    {
        $this->db->prepare(
            'UPDATE gastos_recurrentes SET activo = 0, updated_at = NOW()
             WHERE user_id = ? AND tarjeta_id = ? AND activo = 1'
        )->execute([$userId, $cardId]);
    }

}
