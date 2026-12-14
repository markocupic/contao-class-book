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

namespace Markocupic\ContaoClassBook\Service\Template;

use Doctrine\DBAL\Connection;
use Markocupic\ContaoClassBook\Exception\TemplateException;
use Markocupic\ContaoClassBook\Exception\ValidationException;
use Markocupic\ContaoClassBook\Service\MasterData\MasterDataService;
use Markocupic\ContaoClassBook\Service\MasterData\ResourceDefinitions;

/**
 * Offers the templates and imports one into the master data of a member. Records the
 * member already has are skipped, nothing is changed or deleted.
 */
class TemplateService
{
    /**
     * The fields that tell whether a member already has a record of a template.
     */
    private const KEYS = [
        'period' => ['number'],
        'holiday' => ['title', 'startDate'],
        'subject' => ['shortTitle'],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly TemplateRepository $repository,
        private readonly MasterDataService $masterData,
    ) {
    }

    /**
     * The templates of all lists, with their records for a preview.
     *
     * @return array<string, list<array{id: string, title: string, description: string, records: list<array<string, mixed>>}>>
     */
    public function getAll(): array
    {
        $all = [];

        foreach (TemplateRepository::RESOURCES as $resource) {
            $all[$resource] = array_map(
                fn (Template $template): array => [
                    'id' => $template->id,
                    'title' => $template->title,
                    'description' => $template->description,
                    'records' => array_map(fn (array $record): array => $this->pick($resource, $record), $template->records),
                ],
                $this->repository->findByResource($resource),
            );
        }

        return $all;
    }

    /**
     * @return array{created: int, skipped: int}
     *
     * @throws TemplateException
     */
    public function import(int $memberId, string $resource, string $id): array
    {
        $template = $this->repository->find($resource, $id);

        if (null === $template) {
            throw new TemplateException('The template does not exist.');
        }

        $existing = array_map(
            fn (array $record): string => $this->getKey($resource, $record),
            $this->masterData->getList($memberId, $resource),
        );

        $created = 0;
        $skipped = 0;

        $this->connection->beginTransaction();

        try {
            foreach ($template->records as $record) {
                $record = $this->pick($resource, $record);
                $key = $this->getKey($resource, $record);

                if (\in_array($key, $existing, true)) {
                    ++$skipped;

                    continue;
                }

                $this->masterData->save($memberId, $resource, null, $record);

                $existing[] = $key;
                ++$created;
            }

            $this->connection->commit();
        } catch (ValidationException $exception) {
            $this->connection->rollBack();

            throw new TemplateException('A record of the template is invalid: '.json_encode($exception->getErrors()), 0, $exception);
        } catch (\Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Only the fields of the list: a template cannot set anything else.
     *
     * @param array<string, mixed> $record
     *
     * @return array<string, mixed>
     */
    private function pick(string $resource, array $record): array
    {
        return array_intersect_key($record, ResourceDefinitions::get($resource)['fields']);
    }

    /**
     * @param array<string, mixed> $record
     */
    private function getKey(string $resource, array $record): string
    {
        return implode(
            "\n",
            array_map(
                static fn (string $field): string => mb_strtolower(trim((string) ($record[$field] ?? ''))),
                self::KEYS[$resource],
            ),
        );
    }
}
