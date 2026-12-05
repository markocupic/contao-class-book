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

use Markocupic\ContaoClassBook\Exception\RecordInUseException;
use Markocupic\ContaoClassBook\Exception\RecordNotFoundException;
use Markocupic\ContaoClassBook\Security\ApiAuthenticator;
use Markocupic\ContaoClassBook\Service\SchoolYearService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Delete a school year together with its entries, its timetable and its groups.
 *
 * - summary: what would be deleted and what stands in the way ({id})
 * - delete: delete it ({id})
 */
#[AsController]
#[Route('/_class_book/api/school-year/{action}', name: self::ROUTE, requirements: ['action' => 'summary|delete'], defaults: ['_scope' => 'frontend', '_token_check' => false], methods: ['POST'])]
final class SchoolYearController extends AbstractApiController
{
    public const ROUTE = 'markocupic_contao_class_book_api_school_year';

    public function __construct(
        private readonly ApiAuthenticator $authenticator,
        private readonly SchoolYearService $schoolYears,
    ) {
    }

    public function __invoke(string $action, Request $request): JsonResponse
    {
        $memberId = $this->authenticator->getMemberId($request);

        if (null === $memberId) {
            return $this->unauthorized();
        }

        if ('delete' === $action && !$this->authenticator->canWrite($request)) {
            return $this->readOnly();
        }

        $id = $this->getPayload($request)['id'] ?? null;

        if (!\is_int($id)) {
            return $this->json(['error' => 'badRequest'], Response::HTTP_BAD_REQUEST);
        }

        try {
            if ('delete' === $action) {
                return $this->json(['deleted' => $this->schoolYears->delete($memberId, $id)]);
            }

            return $this->json(['summary' => $this->schoolYears->getSummary($memberId, $id)]);
        } catch (RecordNotFoundException) {
            return $this->json(['error' => 'notFound'], Response::HTTP_NOT_FOUND);
        } catch (RecordInUseException) {
            return $this->json(['error' => 'inUse'], Response::HTTP_CONFLICT);
        }
    }
}
