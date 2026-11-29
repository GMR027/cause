<?php

declare(strict_types=1);

namespace Cauce\Controllers;

use Cauce\Helpers\View;
use Cauce\Services\AuthService;
use Cauce\Services\MejoraService;

/**
 * Sección «Mejora»: aprendizaje, salud y desarrollo personal del método.
 */
final class MejoraController
{
    public function index(): void
    {
        $user = $this->user();

        echo View::render('mejora/index', array_merge(
            (new MejoraService())->panel($user),
            ['title' => __('mejora.title')]
        ), 'layouts/app');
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
