<?php

declare(strict_types=1);

namespace Cauce\Services;

use Cauce\Config\Database;
use Cauce\Repositories\CreditCardRepository;
use Cauce\Repositories\DebtRepository;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Tarjetas de crédito: datos opcionales, consumo y detalle de gastos.
 *
 * El saldo de la tarjeta es el mismo `deudas.saldo_actual_centavos` que ya
 * usan Deudas y Patrimonio. No se mantiene un segundo saldo.
 */
final class CreditCardService
{
    private CreditCardRepository $repo;

    private PDO $db;

    public function __construct(?CreditCardRepository $repo = null, ?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
        $this->repo = $repo ?? new CreditCardRepository($this->db);
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    public function panel(array $user): array
    {
        $userId = (int) $user['id'];
        $principal = (new CurrencyService())->principal($user);
        $cards = $this->repo->allForUser($userId);
        $period = (new PeriodoService())->calcularPeriodo($user);
        $inicio = $period['inicio']->format('Y-m-d H:i:s');
        $fin = $period['fin']->format('Y-m-d H:i:s');
        $today = new DateTimeImmutable('today', (new PeriodoService())->userTimezone($user));
        $activeCards = [];
        $archivedCards = [];
        $totalConsumo = 0;
        $totalLimite = 0;
        $totalDisponible = 0;
        $tienenLimite = 0;

        foreach ($cards as &$card) {
            $cardId = (int) $card['id'];
            $balance = max(0, (int) $card['saldo_actual_centavos']);
            $balancePrincipal = $card['saldo_actual_principal_centavos'] !== null
                ? max(0, (int) $card['saldo_actual_principal_centavos'])
                : ($this->toPrincipal($user, $balance, (string) $card['moneda']) ?? 0);
            $limit = $card['limite_credito_centavos'] !== null
                ? max(0, (int) $card['limite_credito_centavos'])
                : null;
            $limitPrincipal = $limit !== null
                ? $this->toPrincipal($user, $limit, (string) $card['moneda'])
                : null;
            $available = $limit !== null ? max(0, $limit - $balance) : null;
            $availablePrincipal = $limitPrincipal !== null ? max(0, $limitPrincipal - $balancePrincipal) : null;
            $nextPayment = $this->nextPaymentDate($card, $user);
            $card['saldo_centavos'] = $balance;
            $card['saldo_principal_centavos'] = $balancePrincipal;
            $card['limite_centavos'] = $limit;
            $card['limite_principal_centavos'] = $limitPrincipal;
            $card['disponible_centavos'] = $available;
            $card['disponible_principal_centavos'] = $availablePrincipal;
            $card['uso'] = $limit !== null && $limit > 0
                ? min(100, (int) round(($balance / $limit) * 100))
                : null;
            $card['proximo_pago'] = $nextPayment;
            $card['dias_para_pago'] = $nextPayment !== null
                ? (int) $today->diff(new DateTimeImmutable($nextPayment, $today->getTimezone()))->format('%r%a')
                : null;
            $card['archivada'] = !empty($card['archivada_at']);
            $card['recurrentes_activos'] = (int) ($card['recurrentes_activos'] ?? 0);
            $card['gastos_count'] = (int) ($card['gastos_count'] ?? 0);
            $breakdown = $this->repo->breakdownForCard($cardId, $userId, $inicio, $fin);
            $card['top_categoria'] = $breakdown[0]['subcategoria'] ?? null;
            $card['top_categoria_centavos'] = (int) ($breakdown[0]['total_centavos'] ?? 0);

            if ($card['archivada']) {
                $archivedCards[] = $card;
                continue;
            }

            $activeCards[] = $card;
            $totalConsumo += $balancePrincipal;

            if ($limitPrincipal !== null) {
                $tienenLimite++;
                $totalLimite += $limitPrincipal;
                $totalDisponible += $availablePrincipal ?? 0;
            }
        }
        unset($card);

        return [
            'cards' => $activeCards,
            'archived_cards' => $archivedCards,
            'total_consumo_centavos' => $totalConsumo,
            'total_limite_centavos' => $tienenLimite > 0 ? $totalLimite : null,
            'total_disponible_centavos' => $tienenLimite > 0 ? $totalDisponible : null,
            'active_count' => count($activeCards),
            'archived_count' => count($archivedCards),
            'currency' => $principal,
            'period' => ['inicio' => $inicio, 'fin' => $fin],
        ];
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    public function detail(array $user, int $id, string $scope = 'periodo'): array
    {
        $userId = (int) $user['id'];
        $card = $this->repo->findForUser($id, $userId);

        if ($card === null) {
            throw new RuntimeException('cards.errors.not_found');
        }

        $scope = $scope === 'todo' ? 'todo' : 'periodo';
        $period = (new PeriodoService())->calcularPeriodo($user);
        $inicio = $period['inicio']->format('Y-m-d H:i:s');
        $fin = $period['fin']->format('Y-m-d H:i:s');
        $filterInicio = $scope === 'periodo' ? $inicio : null;
        $filterFin = $scope === 'periodo' ? $fin : null;
        $balance = max(0, (int) $card['saldo_actual_centavos']);
        $balancePrincipal = $card['saldo_actual_principal_centavos'] !== null
            ? max(0, (int) $card['saldo_actual_principal_centavos'])
            : ($this->toPrincipal($user, $balance, (string) $card['moneda']) ?? 0);
        $limit = $card['limite_credito_centavos'] !== null
            ? max(0, (int) $card['limite_credito_centavos'])
            : null;
        $limitPrincipal = $limit !== null ? $this->toPrincipal($user, $limit, (string) $card['moneda']) : null;
        $charges = $this->repo->chargesForCard($id, $userId, $filterInicio, $filterFin);
        $breakdown = $this->repo->breakdownForCard($id, $userId, $filterInicio, $filterFin);
        $recurring = $this->repo->recurringForCard($id, $userId);
        $payments = (new DebtRepository($this->db))->paymentsForDebt($id, $userId);
        $chargesTotal = 0;

        foreach ($breakdown as $row) {
            $chargesTotal += (int) $row['total_principal_centavos'];
        }

        foreach ($breakdown as &$row) {
            $row['porcentaje'] = $chargesTotal > 0
                ? min(100, (int) round(((int) $row['total_principal_centavos'] / $chargesTotal) * 100))
                : 0;
        }
        unset($row);

        $today = new DateTimeImmutable('today', (new PeriodoService())->userTimezone($user));
        $nextPayment = $this->nextPaymentDate($card, $user);

        $card['saldo_centavos'] = $balance;
        $card['saldo_principal_centavos'] = $balancePrincipal;
        $card['limite_centavos'] = $limit;
        $card['limite_principal_centavos'] = $limitPrincipal;
        $card['disponible_centavos'] = $limit !== null ? max(0, $limit - $balance) : null;
        $card['disponible_principal_centavos'] = $limitPrincipal !== null ? max(0, $limitPrincipal - $balancePrincipal) : null;
        $card['uso'] = $limit !== null && $limit > 0 ? min(100, (int) round(($balance / $limit) * 100)) : null;
        $card['proximo_pago'] = $nextPayment;
        $card['dias_para_pago'] = $nextPayment !== null
            ? (int) $today->diff(new DateTimeImmutable($nextPayment, $today->getTimezone()))->format('%r%a')
            : null;
        $card['archivada'] = !empty($card['archivada_at']);
        $recurringActive = array_values(array_filter(
            $recurring,
            static fn (array $row): bool => (int) ($row['activo'] ?? 0) === 1
        ));

        return [
            'card' => $card,
            'charges' => $charges,
            'breakdown' => $breakdown,
            'charges_total_centavos' => $chargesTotal,
            'recurring' => $recurring,
            'recurring_active_count' => count($recurringActive),
            'payments' => $payments,
            'scope' => $scope,
            'period' => ['inicio' => $inicio, 'fin' => $fin],
            'can_archive' => $balance <= 0,
            'can_delete' => $balance <= 0 && !$this->repo->hasChargesOrPayments($id, $userId),
            'currency' => (new CurrencyService())->principal($user),
        ];
    }

    /**
     * @param array<string, mixed> $user
     * @return list<array<string, mixed>>
     */
    public function selectable(array $user): array
    {
        return $this->repo->allForUser((int) $user['id'], false);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $data
     */
    public function create(array $user, array $data): int
    {
        $normalized = $this->normalize($user, $data);

        return $this->repo->create($normalized);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $data
     */
    public function update(array $user, int $id, array $data): void
    {
        $card = $this->requireCard($user, $id);
        $normalized = $this->normalize($user, $data, $card);

        if ((string) $normalized['moneda'] !== (string) $card['moneda']
            && ((int) $card['saldo_actual_centavos'] > 0 || $this->repo->hasChargesOrPayments($id, (int) $user['id']))
        ) {
            throw new InvalidArgumentException('cards.errors.currency_locked');
        }

        $normalized['saldo_actual_centavos'] = (int) $card['saldo_actual_centavos'];
        $normalized['moneda_original'] = (string) $card['moneda'];
        $this->repo->update($id, (int) $user['id'], $normalized);
    }

    /**
     * @param array<string, mixed> $user
     */
    public function archive(array $user, int $id): void
    {
        $card = $this->requireCard($user, $id);

        if ((int) $card['saldo_actual_centavos'] > 0) {
            throw new InvalidArgumentException('cards.errors.balance');
        }

        $this->db->beginTransaction();

        try {
            $this->repo->archive($id, (int) $user['id']);
            $this->repo->deactivateRecurring($id, (int) $user['id']);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $user
     */
    public function unarchive(array $user, int $id): void
    {
        $this->requireCard($user, $id);
        $this->repo->unarchive($id, (int) $user['id']);
    }

    /**
     * @param array<string, mixed> $user
     */
    public function delete(array $user, int $id): void
    {
        $card = $this->requireCard($user, $id);

        if ((int) $card['saldo_actual_centavos'] > 0) {
            throw new InvalidArgumentException('cards.errors.balance_delete');
        }

        if ($this->repo->hasChargesOrPayments($id, (int) $user['id'])) {
            throw new InvalidArgumentException('cards.errors.has_history');
        }

        $this->repo->deactivateRecurring($id, (int) $user['id']);
        (new DebtService())->delete($user, $id);
    }

    /**
     * Próximo día de pago de la tarjeta en la zona horaria del usuario.
     *
     * @param array<string, mixed> $card
     * @param array<string, mixed> $user
     */
    public function nextPaymentDate(array $card, array $user): ?string
    {
        $day = (int) ($card['dia_pago'] ?? 0);

        if ($day < 1 || $day > 31) {
            return null;
        }

        $today = new DateTimeImmutable('today', (new PeriodoService())->userTimezone($user));
        $candidate = $this->dateForDay($today, $day);

        if ($candidate < $today) {
            $candidate = $this->dateForDay($today->modify('first day of next month'), $day);
        }

        return $candidate->format('Y-m-d');
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $existing
     * @return array<string, mixed>
     */
    private function normalize(array $user, array $data, ?array $existing = null): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) ($data['nombre'] ?? '')) ?? '');
        $currency = (new CurrencyService())->validateCode(
            trim((string) ($data['moneda'] ?? '')) !== ''
                ? (string) $data['moneda']
                : (string) ($existing['moneda'] ?? $user['moneda_activa'] ?? 'MXN')
        );
        $balance = $existing !== null
            ? max(0, (int) $existing['saldo_actual_centavos'])
            : (parse_money_cents((string) ($data['saldo_actual'] ?? '')) ?? 0);
        $limit = $this->moneyOrNull($data['limite_credito'] ?? null);
        $minimum = $this->moneyOrNull($data['pago_minimo'] ?? null);
        $rate = $this->decimalOrNull($data['tasa_interes'] ?? null, 0, 100);
        $gat = $this->decimalOrNull($data['gat'] ?? null, 0, 999.99);
        $cutoff = $this->dayOrNull($data['dia_corte'] ?? null);
        $payment = $this->dayOrNull($data['dia_pago'] ?? null);
        $last4 = trim((string) ($data['ultimos4'] ?? ''));
        $last4 = preg_replace('/\D+/', '', $last4) ?? '';

        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidArgumentException('cards.errors.name');
        }

        if ($balance < 0) {
            throw new InvalidArgumentException('cards.errors.balance_invalid');
        }

        if ($limit !== null && $limit <= 0) {
            throw new InvalidArgumentException('cards.errors.limit');
        }

        if ($minimum !== null && $minimum < 0) {
            throw new InvalidArgumentException('cards.errors.minimum');
        }

        if ($last4 !== '' && strlen($last4) !== 4) {
            throw new InvalidArgumentException('cards.errors.last4');
        }

        if ($rate !== null && ($rate < 0 || $rate > 100)) {
            throw new InvalidArgumentException('cards.errors.rate');
        }

        if ($gat !== null && ($gat < 0 || $gat > 999.99)) {
            throw new InvalidArgumentException('cards.errors.gat');
        }

        if ($cutoff !== null && ($cutoff < 1 || $cutoff > 31)) {
            throw new InvalidArgumentException('cards.errors.cutoff');
        }

        if ($payment !== null && ($payment < 1 || $payment > 31)) {
            throw new InvalidArgumentException('cards.errors.payment_day');
        }

        return [
            'user_id' => (int) $user['id'],
            'nombre' => mb_substr($name, 0, 120),
            'moneda' => $currency,
            'saldo_actual_centavos' => $balance,
            'banco' => $this->textOrNull($data['banco'] ?? null, 80),
            'marca' => $this->textOrNull($data['marca'] ?? null, 40),
            'ultimos4' => $last4 !== '' ? $last4 : null,
            'titular' => $this->textOrNull($data['titular'] ?? null, 120),
            'limite_credito_centavos' => $limit,
            'gat' => $gat,
            'dia_corte' => $cutoff,
            'dia_pago' => $payment,
            'notas' => $this->textOrNull($data['notas'] ?? null, 255),
            'tasa_interes' => $rate,
            'pago_minimo_centavos' => $minimum,
            'fecha_limite' => $this->dateOrNull($data['fecha_limite'] ?? null)
                ?? ($existing['fecha_limite'] ?? null),
        ];
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function requireCard(array $user, int $id): array
    {
        $card = $this->repo->findForUser($id, (int) $user['id']);

        if ($card === null) {
            throw new RuntimeException('cards.errors.not_found');
        }

        return $card;
    }

    /**
     * @param array<string, mixed> $user
     */
    private function toPrincipal(array $user, int $cents, string $currency): ?int
    {
        try {
            return (new CurrencyService())->toPrincipal($user, $cents, $currency, gmdate('Y-m-d'))['centavos'];
        } catch (Throwable) {
            return null;
        }
    }

    private function moneyOrNull(mixed $value): ?int
    {
        if (!is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        $cents = parse_money_cents((string) $value);

        if ($cents === null) {
            throw new InvalidArgumentException('cards.errors.number');
        }

        return $cents;
    }

    private function decimalOrNull(mixed $value, float $min, float $max): ?float
    {
        if (!is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        $normalized = str_replace([' ', ','], ['', '.'], trim((string) $value));

        if (!is_numeric($normalized)) {
            throw new InvalidArgumentException('cards.errors.number');
        }

        $number = (float) $normalized;

        if ($number < $min || $number > $max) {
            throw new InvalidArgumentException('cards.errors.number');
        }

        return round($number, 2);
    }

    private function dayOrNull(mixed $value): ?int
    {
        if (!is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        $value = trim((string) $value);

        if (!ctype_digit($value)) {
            throw new InvalidArgumentException('cards.errors.day');
        }

        return (int) $value;
    }

    private function textOrNull(mixed $value, int $max): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $text = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    private function dateOrNull(mixed $value): ?string
    {
        if (!is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        $date = trim((string) $value);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('cards.errors.date');
        }

        return $date;
    }

    private function dateForDay(DateTimeImmutable $month, int $day): DateTimeImmutable
    {
        $lastDay = (int) $month->format('t');

        return $month->setDate(
            (int) $month->format('Y'),
            (int) $month->format('n'),
            min($day, $lastDay)
        )->setTime(0, 0, 0);
    }
}
