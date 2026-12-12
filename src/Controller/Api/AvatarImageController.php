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

use Contao\FrontendUser;
use Markocupic\ContaoClassBook\Security\ApiAuthenticator;
use Markocupic\ContaoClassBook\Service\Avatar\AvatarService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Delivers the picture of the logged in member, and only that one.
 *
 * The app shows it with an image tag, which cannot send the access token: the session is
 * enough here, because nothing is changed and nobody else's data is delivered. So the
 * folder with the avatars does not have to be public.
 */
#[AsController]
#[Route('/_class_book/avatar', name: self::ROUTE, defaults: ['_scope' => 'frontend'], methods: ['GET'])]
final class AvatarImageController
{
    public const ROUTE = 'markocupic_contao_class_book_avatar';

    public function __construct(
        private readonly Security $security,
        private readonly AvatarService $avatars,
    ) {
    }

    public function __invoke(): Response
    {
        $user = $this->security->getUser();

        if (!$user instanceof FrontendUser || !$this->security->isGranted(ApiAuthenticator::ROLE)) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        $avatar = $this->avatars->get((int) $user->id);

        if (null === $avatar) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        $response = new Response($avatar['content']);

        $response->headers->set('Content-Type', $avatar['mimeType']);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // The address changes with every new picture (parameter "v")
        $response->headers->set('Cache-Control', 'private, max-age=31536000, immutable');

        return $response;
    }
}
