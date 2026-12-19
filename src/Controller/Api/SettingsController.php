<?php

declare(strict_types=1);

/*
 * This file is part of Contao Class Book.
 *
 * (c) Marko Cupic <m.cupic@gmx.ch>
 * @license MIT
 * For the full copyright and license information,
 * please view the LICENSE file that was distributed with this source code.
 * @link https://github.com/markocupic/contao-class-book
 */

namespace Markocupic\ContaoClassBook\Controller\Api;

use Markocupic\ContaoClassBook\Exception\ValidationException;
use Markocupic\ContaoClassBook\Security\ApiAuthenticator;
use Markocupic\ContaoClassBook\Service\Settings\SettingsService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The settings of the logged in member for the app.
 *
 * They always belong to the own account, also while the app shows a shared class book.
 */
#[AsController]
#[Route('/_class_book/api/settings/save', name: self::ROUTE, defaults: ['_scope' => 'frontend', '_token_check' => false], methods: ['POST'])]
final class SettingsController extends AbstractApiController
{
    public const ROUTE = 'markocupic_contao_class_book_api_settings';

    public function __construct(
        private readonly ApiAuthenticator $authenticator,
        private readonly SettingsService $settings,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->authenticator->getMember($request);

        if (null === $user) {
            return $this->unauthorized();
        }

        $input = $this->getPayload($request)['settings'] ?? null;

        if (!\is_array($input)) {
            return $this->json(['error' => 'badRequest'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $settings = $this->settings->save((int) $user->id, $input);
        } catch (ValidationException $exception) {
            return $this->json(['error' => 'validation', 'errors' => $exception->getErrors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json(['settings' => $settings]);
    }
}
