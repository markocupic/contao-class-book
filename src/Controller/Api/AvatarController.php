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
use Markocupic\ContaoClassBook\Service\Avatar\AvatarService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The picture of the logged in member: upload a new one or delete it.
 *
 * It always belongs to the own account, also while the app shows a shared class book.
 */
#[AsController]
#[Route('/_class_book/api/avatar/{action}', name: self::ROUTE, requirements: ['action' => 'save|delete'], defaults: ['_scope' => 'frontend', '_token_check' => false], methods: ['POST'])]
final class AvatarController extends AbstractApiController
{
    public const ROUTE = 'markocupic_contao_class_book_api_avatar';

    public function __construct(
        private readonly ApiAuthenticator $authenticator,
        private readonly AvatarService $avatars,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function __invoke(Request $request, string $action): JsonResponse
    {
        $user = $this->authenticator->getMember($request);

        if (null === $user) {
            return $this->unauthorized();
        }

        $memberId = (int) $user->id;

        if ('delete' === $action) {
            $this->avatars->delete($memberId);

            return $this->json(['avatar' => null]);
        }

        $folder = $this->avatars->getFolder((int) $this->authenticator->getElementId($request));

        if (null === $folder) {
            return $this->json(['error' => 'badRequest'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->avatars->save($memberId, $folder, $this->getImage($request));
        } catch (ValidationException $exception) {
            return $this->json(['error' => 'validation', 'errors' => $exception->getErrors()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json(['avatar' => $this->urlGenerator->generate(AvatarImageController::ROUTE, ['v' => $this->avatars->getVersion($memberId)])]);
    }

    /**
     * The browser sends the picture as a data URL ("data:image/jpeg;base64,…").
     * Anything else becomes an empty string, which the service rejects.
     */
    private function getImage(Request $request): string
    {
        $image = $this->getPayload($request)['image'] ?? null;

        // Base64 needs a third more room than the file itself
        if (!\is_string($image) || \strlen($image) > 2 * AvatarService::MAX_BYTES) {
            return '';
        }

        if (1 !== preg_match('~^data:image/[a-z]+;base64,([A-Za-z0-9+/=]+)$~', $image, $matches)) {
            return '';
        }

        $data = base64_decode($matches[1], true);

        return false === $data ? '' : $data;
    }
}
