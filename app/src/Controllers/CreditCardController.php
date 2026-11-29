<?php

declare(strict_types=1);

namespace Cauce\Controllers;

use Cauce\Helpers\Flash;
use Cauce\Helpers\Logger;
use Cauce\Helpers\View;
use Cauce\Services\AuthService;
use Cauce\Services\CoverService;
use Cauce\Services\CreditCardService;
use Cauce\Services\DebtService;
use Cauce\Services\MoneyFxService;
use Cauce\Services\SavingsService;
use Throwable;

/**
 * Tarjetas de crédito: listado, detalle, pagos y mantenimiento.
 */
final class CreditCardController
{
    private CreditCardService $service;

    public function __construct()
    {
        $this->service = new CreditCardService();
    }

    public function index(): void
    {
        $user = $this->user();

        echo View::render('cards/index', array_merge(
            $this->service->panel($user),
            ['title' => __('cards.title')]
        ), 'layouts/app');
    }

    public function show(): void
    {
        $user = $this->user();
        $id = (int) ($_GET['id'] ?? 0);
        $scope = (string) ($_GET['alcance'] ?? 'periodo');

        try {
            $data = $this->service->detail($user, $id, $scope);
        } catch (Throwable $exception) {
            $this->flashError($exception);
            redirect('/tarjetas');
        }

        $debtService = new DebtService();
        $categories = $debtService->paymentCategories($user);

        echo View::render('cards/show', array_merge($data, [
            'title' => __('cards.show.title'),
            'categories' => $categories,
            'default_category' => $debtService->defaultPaymentCategory($user),
            'savings_bags' => (new SavingsService())->debtSources($user),
        ]), 'layouts/app');
    }

    public function store(): void
    {
        $user = $this->user();

        if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            Flash::error('covers.errors.too_big');
            redirect('/tarjetas');
        }

        try {
            $id = $this->service->create($user, $this->dataFromPost());
            $coverError = $this->saveCover($user, $id);
            Flash::success('cards.flash.created');

            if ($coverError !== null) {
                Flash::error($coverError);
            }

            redirect('/tarjetas/ver?id=' . $id);
        } catch (Throwable $exception) {
            $this->flashError($exception);
        }

        redirect('/tarjetas');
    }

    public function update(): void
    {
        $user = $this->user();
        $id = (int) input('id', '0');

        if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            Flash::error('covers.errors.too_big');
            redirect($id > 0 ? '/tarjetas/ver?id=' . $id : '/tarjetas');
        }

        try {
            $this->service->update($user, $id, $this->dataFromPost());
            $coverError = $this->saveCover($user, $id);
            Flash::success('cards.flash.updated');

            if ($coverError !== null) {
                Flash::error($coverError);
            }
        } catch (Throwable $exception) {
            $this->flashError($exception);
        }

        redirect($id > 0 ? '/tarjetas/ver?id=' . $id : '/tarjetas');
    }

    public function archive(): void
    {
        $user = $this->user();
        $id = (int) input('id', '0');

        try {
            $this->service->archive($user, $id);
            Flash::success('cards.flash.archived');
        } catch (Throwable $exception) {
            $this->flashError($exception);
        }

        redirect('/tarjetas/ver?id=' . $id);
    }

    public function unarchive(): void
    {
        $user = $this->user();
        $id = (int) input('id', '0');

        try {
            $this->service->unarchive($user, $id);
            Flash::success('cards.flash.unarchived');
        } catch (Throwable $exception) {
            $this->flashError($exception);
        }

        redirect('/tarjetas/ver?id=' . $id);
    }

    public function delete(): void
    {
        $user = $this->user();
        $id = (int) input('id', '0');

        try {
            $this->service->delete($user, $id);
            Flash::success('cards.flash.deleted');
            redirect('/tarjetas');
        } catch (Throwable $exception) {
            $this->flashError($exception);
        }

        redirect('/tarjetas/ver?id=' . $id);
    }

    public function pay(): void
    {
        $user = $this->user();
        $id = (int) input('deuda_id', '0');

        try {
            $result = (new DebtService())->pay(
                $user,
                $id,
                parse_money_cents((string) input('monto', '')) ?? 0,
                (string) input('fecha', gmdate('Y-m-d')),
                input('nota'),
                (string) input('origen', 'ingreso'),
                input('parte_metodo'),
                $this->paymentSource((string) input('bolsa', ''))
            );
            Flash::success(!empty($result['settled']) ? 'cards.flash.paid_off' : 'cards.flash.payment_saved');

            if (empty($result['settled'])) {
                MoneyFxService::queue(
                    $user,
                    'out',
                    (int) ($result['amount_centavos'] ?? 0),
                    (string) ($result['debt']['moneda'] ?? '')
                );
            }
        } catch (Throwable $exception) {
            Logger::warning('No se pudo registrar el pago de la tarjeta', [
                'user_id' => $user['id'] ?? null,
                'tarjeta_id' => $id,
                'error' => $exception->getMessage(),
            ]);
            $this->flashError($exception);
        }

        redirect('/tarjetas/ver?id=' . $id);
    }

    /**
     * @return array<string, mixed>
     */
    private function dataFromPost(): array
    {
        return [
            'nombre' => (string) input('nombre', ''),
            'moneda' => (string) input('moneda', ''),
            'saldo_actual' => (string) input('saldo_actual', ''),
            'banco' => (string) input('banco', ''),
            'marca' => (string) input('marca', ''),
            'ultimos4' => (string) input('ultimos4', ''),
            'titular' => (string) input('titular', ''),
            'limite_credito' => (string) input('limite_credito', ''),
            'tasa_interes' => (string) input('tasa_interes', ''),
            'gat' => (string) input('gat', ''),
            'pago_minimo' => (string) input('pago_minimo', ''),
            'dia_corte' => (string) input('dia_corte', ''),
            'dia_pago' => (string) input('dia_pago', ''),
            'notas' => (string) input('notas', ''),
            'color_plastico' => (string) input('color_plastico', ''),
            'fecha_limite' => (string) input('fecha_limite', ''),
        ];
    }

    /**
     * Guarda o quita la imagen del plástico sin impedir que la tarjeta se guarde.
     *
     * @param array<string, mixed> $user
     */
    private function saveCover(array $user, int $id): ?string
    {
        $cover = new CoverService();
        $file = $_FILES['portada'] ?? null;
        $hasFile = is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        try {
            if ($hasFile) {
                $cover->upload((int) $user['id'], 'tarjeta', $id, $file);
            } elseif (!empty($_POST['quitar_portada'])) {
                $cover->remove((int) $user['id'], 'tarjeta', $id);
            }
        } catch (Throwable $exception) {
            $message = $exception->getMessage();

            return str_starts_with($message, 'covers.errors.') ? $message : 'covers.errors.upload';
        }

        return null;
    }

    /**
     * «bolsa» llega como "c:ID" (la bolsa, sin meta) o "m:ID" (una meta de la bolsa).
     *
     * @return array{cuenta_id: int|null, meta_id: int|null, tarjeta_id: null}
     */
    private function paymentSource(string $bag): array
    {
        $accountId = null;
        $metaId = null;

        if (preg_match('/^([cm]):(\d{1,18})$/', $bag, $matches) === 1) {
            if ($matches[1] === 'c') {
                $accountId = (int) $matches[2];
            } else {
                $metaId = (int) $matches[2];
            }
        }

        return ['cuenta_id' => $accountId, 'meta_id' => $metaId, 'tarjeta_id' => null];
    }

    private function flashError(Throwable $exception): void
    {
        $message = $exception->getMessage();

        if (str_starts_with($message, 'cards.errors.') || str_starts_with($message, 'covers.errors.')) {
            Flash::error($message);
            return;
        }

        $key = match (true) {
            $message === 'sin_tasa' => 'currency.errors.no_rate',
            $message === 'Moneda no válida.' => 'currency.errors.invalid',
            $message === 'sin_ingreso' => 'debts.errors.no_income',
            $message === 'fuera_periodo' => 'debts.errors.out_of_period',
            $message === 'origen_invalido' => 'debts.errors.origin',
            $message === 'sin_bolsa' => 'debts.errors.no_bag',
            $message === 'moneda_bolsa' => 'debts.errors.bag_currency',
            $message === 'misma_tarjeta' => 'debts.errors.same_card',
            $message === 'moneda_tarjeta' => 'debts.errors.card_currency',
            $message === 'savings.errors.assigned_withdraw' => 'savings.errors.assigned_withdraw',
            $message === 'savings.errors.account_archived' => 'savings.errors.account_archived',
            $message === 'savings.errors.account_not_found' => 'savings.errors.account_not_found',
            str_contains($message, 'retirar más') => 'debts.errors.bag_funds',
            str_contains($message, 'período') || str_contains($message, 'periodo') => 'debts.errors.out_of_period',
            str_contains($message, 'fecha no es válida') => 'debts.errors.date',
            str_contains($message, 'no existe') => 'debts.errors.not_found',
            str_contains($message, 'liquidada') => 'debts.errors.closed',
            str_contains($message, 'superar el saldo') => 'debts.errors.overpay',
            str_contains($message, 'categoría') => 'debts.errors.category',
            str_contains($message, 'pago') => 'debts.errors.amount',
            default => 'cards.errors.generic',
        };

        Flash::error($key);
    }

    /**
     * @return array<string, mixed>
     */
    private function user(): array
    {
        $user = AuthService::user();

        if ($user === null) {
            redirect('/login');
        }

        return $user;
    }
}
