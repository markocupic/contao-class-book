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

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads the templates from folders with YAML files:
 *
 *     resource: period
 *     title: '13 Lektionen à 45 Minuten'
 *     description: '07:20 bis 18:35'
 *     records:
 *         - { number: 1, startTime: '07:20', endTime: '08:05' }
 *
 * The name of the file is the id of the template. A later folder replaces a template of
 * an earlier one with the same file name. Files that cannot be read are skipped: a typo
 * in a custom template must not break the app.
 */
class TemplateRepository
{
    /**
     * The lists a template may fill: they do not refer to other records.
     */
    public const RESOURCES = ['period', 'holiday', 'subject'];

    private const MAX_RECORDS = 200;

    /**
     * @var array<string, Template>|null
     */
    private array|null $templates = null;

    /**
     * @param list<string> $paths
     */
    public function __construct(private readonly array $paths)
    {
    }

    /**
     * @return list<Template>
     */
    public function findByResource(string $resource): array
    {
        return array_values(array_filter(
            $this->load(),
            static fn (Template $template): bool => $template->resource === $resource,
        ));
    }

    public function find(string $resource, string $id): Template|null
    {
        $template = $this->load()[$id] ?? null;

        return null !== $template && $template->resource === $resource ? $template : null;
    }

    /**
     * @return array<string, Template>
     */
    private function load(): array
    {
        if (null !== $this->templates) {
            return $this->templates;
        }

        $templates = [];

        foreach ($this->paths as $path) {
            foreach ($this->getFiles($path) as $file) {
                $id = pathinfo($file, PATHINFO_FILENAME);
                $template = $this->read($id, $file);

                if (null !== $template) {
                    $templates[$id] = $template;
                }
            }
        }

        uasort($templates, static fn (Template $a, Template $b): int => strnatcasecmp($a->title, $b->title));

        return $this->templates = $templates;
    }

    /**
     * @return list<string>
     */
    private function getFiles(string $path): array
    {
        if (!is_dir($path)) {
            return [];
        }

        $files = [...(glob($path.'/*.yaml') ?: []), ...(glob($path.'/*.yml') ?: [])];

        sort($files);

        return $files;
    }

    private function read(string $id, string $file): Template|null
    {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $id)) {
            return null;
        }

        try {
            $data = Yaml::parseFile($file);
        } catch (ParseException) {
            return null;
        }

        if (!\is_array($data) || !\in_array($data['resource'] ?? null, self::RESOURCES, true)) {
            return null;
        }

        $title = $data['title'] ?? null;
        $records = $data['records'] ?? null;

        if (!\is_string($title) || '' === trim($title) || !\is_array($records) || [] === $records || \count($records) > self::MAX_RECORDS) {
            return null;
        }

        foreach ($records as $record) {
            if (!\is_array($record) || array_is_list($record)) {
                return null;
            }
        }

        $description = $data['description'] ?? '';

        return new Template($id, $data['resource'], trim($title), \is_string($description) ? trim($description) : '', array_values($records));
    }
}
