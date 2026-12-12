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

namespace Markocupic\ContaoClassBook\Tests;

use PHPUnit\Framework\TestCase;

/**
 * A static closure has no $this. PHP only notices when the closure runs, e.g. for
 * the first member with a shared class book, so the code is checked here.
 */
class StaticClosureTest extends TestCase
{
    public function testStaticClosuresDoNotUseThis(): void
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__).'/src', \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }

            foreach ($this->findLines((string) file_get_contents($file->getPathname())) as $line) {
                $found[] = $file->getFilename().':'.$line;
            }
        }

        $this->assertSame([], $found);
    }

    public function testFindsThisInStaticClosures(): void
    {
        $code = <<<'PHP'
            <?php
            $a = array_map(static fn (array $row): string => $this->name($row), $rows);
            $b = array_map(static fn (array $row): string => $row['name'], $this->rows());
            $c = static function () { return $this->name; };
            $d = fn (): string => $this->name;
            PHP;

        $this->assertSame([2, 4], $this->findLines($code));
    }

    /**
     * @return list<int> the lines of static closures that use $this
     */
    private function findLines(string $code): array
    {
        $tokens = token_get_all($code);
        $count = \count($tokens);
        $lines = [];

        for ($i = 0; $i < $count; ++$i) {
            if (!\is_array($tokens[$i]) || T_STATIC !== $tokens[$i][0]) {
                continue;
            }

            $next = $i + 1;

            while ($next < $count && \is_array($tokens[$next]) && T_WHITESPACE === $tokens[$next][0]) {
                ++$next;
            }

            if ($next >= $count || !\is_array($tokens[$next]) || !\in_array($tokens[$next][0], [T_FN, T_FUNCTION], true)) {
                continue;
            }

            if ($this->usesThis($tokens, $next, T_FN === $tokens[$next][0])) {
                $lines[] = $tokens[$i][2];
            }
        }

        return $lines;
    }

    /**
     * @param array<int, array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function usesThis(array $tokens, int $start, bool $arrow): bool
    {
        $depth = 0;
        $body = false;
        $count = \count($tokens);

        for ($i = $start + 1; $i < $count; ++$i) {
            $token = $tokens[$i];
            $text = \is_array($token) ? $token[1] : $token;

            if (\is_array($token) && T_VARIABLE === $token[0] && '$this' === $text) {
                return true;
            }

            if (\is_array($token) && T_DOUBLE_ARROW === $token[0] && $arrow && 0 === $depth) {
                $body = true;

                continue;
            }

            if (\in_array($text, ['(', '[', '{'], true)) {
                ++$depth;

                continue;
            }

            if (\in_array($text, [')', ']', '}'], true)) {
                --$depth;

                // The end of a function body, or of the expression around an arrow function
                if ($depth < 0 || (!$arrow && 0 === $depth && '}' === $text)) {
                    return false;
                }

                continue;
            }

            if ($arrow && $body && 0 === $depth && \in_array($text, [',', ';'], true)) {
                return false;
            }
        }

        return false;
    }
}
