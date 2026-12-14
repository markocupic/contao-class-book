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

use Markocupic\ContaoClassBook\Exception\TemplateException;
use Markocupic\ContaoClassBook\Security\ApiAuthenticator;
use Markocupic\ContaoClassBook\Service\MasterData\MasterDataService;
use Markocupic\ContaoClassBook\Service\Template\TemplateRepository;
use Markocupic\ContaoClassBook\Service\Template\TemplateService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Templates for the lists of the master data (periods, holidays, subjects).
 *
 * - list: the templates of all lists
 * - import: add the records of a template to a list ({resource, id}); answers with the
 *   new list and the number of created and skipped records
 */
#[AsController]
#[Route('/_class_book/api/templates/{action}', name: self::ROUTE, requirements: ['action' => 'list|import'], defaults: ['_scope' => 'frontend', '_token_check' => false], methods: ['POST'])]
final class TemplateController extends AbstractApiController
{
    public const ROUTE = 'markocupic_contao_class_book_api_templates';

    public function __construct(
        private readonly ApiAuthenticator $authenticator,
        private readonly TemplateService $templates,
        private readonly MasterDataService $masterData,
    ) {
    }

    public function __invoke(string $action, Request $request): JsonResponse
    {
        $memberId = $this->authenticator->getMemberId($request);

        if (null === $memberId) {
            return $this->unauthorized();
        }

        if ('list' === $action) {
            return $this->json(['templates' => $this->templates->getAll()]);
        }

        if (!$this->authenticator->canWrite($request)) {
            return $this->readOnly();
        }

        $payload = $this->getPayload($request);
        $resource = $payload['resource'] ?? null;
        $id = $payload['id'] ?? null;

        if (!\is_string($id) || !\in_array($resource, TemplateRepository::RESOURCES, true)) {
            return $this->json(['error' => 'badRequest'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $result = $this->templates->import($memberId, $resource, $id);
        } catch (TemplateException) {
            return $this->json(['error' => 'template'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json([...$result, 'records' => $this->masterData->getList($memberId, $resource)]);
    }
}
