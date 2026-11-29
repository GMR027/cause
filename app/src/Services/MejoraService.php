<?php

declare(strict_types=1);

namespace Cauce\Services;

/**
 * Sección «Mejora»: agrupa las categorías del método con tipo `mejora`
 * (aprendizaje, educación, salud, desarrollo personal…).
 *
 * Las categorías solo aparecen si tienen porcentaje mayor que cero en el
 * método activo. El dinero asignado y gastado sale del mismo cálculo que usa
 * el resto del método (asignaciones, movimientos y gastos del período).
 */
final class MejoraService
{
    /**
     * @param array<string, mixed> $user
     * @param array<string, array{tipo: string, asignado: int, gastado: int, disponible: int}>|null $availableMap
     * @return array<string, mixed>
     */
    public function panel(array $user, ?array $availableMap = null): array
    {
        $support = new FinanceSupportService();
        $categories = $support->activeCategoriesByType($user, 'mejora');
        $availableMap ??= (new GastoService())->disponiblePorParte($user);
        $rows = [];
        $assignedTotal = 0;
        $spentTotal = 0;

        foreach ($categories as $category) {
            $name = (string) ($category['nombre'] ?? '');
            $available = $availableMap[$name] ?? [];
            $assigned = max(0, (int) ($available['asignado'] ?? 0));
            $spent = max(0, (int) ($available['gastado'] ?? 0));
            $over = max(0, $spent - $assigned);

            $rows[] = [
                'nombre' => $name,
                'porcentaje' => (float) ($category['porcentaje'] ?? 0),
                'asignado_centavos' => $assigned,
                'gastado_centavos' => $spent,
                'disponible_centavos' => max(0, $assigned - $spent),
                'excedido_centavos' => $over,
                'progreso' => $assigned > 0 ? min(100, (int) round(($spent / $assigned) * 100)) : 0,
                'excedido' => $over > 0,
            ];
            $assignedTotal += $assigned;
            $spentTotal += $spent;
        }

        return [
            'active' => $rows !== [],
            'categories' => $rows,
            'assigned_centavos' => $assignedTotal,
            'spent_centavos' => $spentTotal,
            'available_centavos' => max(0, $assignedTotal - $spentTotal),
            'over_centavos' => max(0, $spentTotal - $assignedTotal),
            'progress' => $assignedTotal > 0
                ? min(100, (int) round(($spentTotal / $assignedTotal) * 100))
                : 0,
            'period' => $support->period($user),
            'currency' => (string) ($user['moneda_activa'] ?? 'MXN'),
        ];
    }

    /**
     * Resumen compacto para el tile de Inicio.
     *
     * @param array<string, mixed> $user
     * @param array<string, array{tipo: string, asignado: int, gastado: int, disponible: int}>|null $availableMap
     * @return array<string, int|bool>
     */
    public function summary(array $user, ?array $availableMap = null): array
    {
        $panel = $this->panel($user, $availableMap);

        return [
            'active' => (bool) $panel['active'],
            'assigned_centavos' => (int) $panel['assigned_centavos'],
            'spent_centavos' => (int) $panel['spent_centavos'],
            'available_centavos' => (int) $panel['available_centavos'],
            'over_centavos' => (int) $panel['over_centavos'],
            'progress' => (int) $panel['progress'],
        ];
    }
}
