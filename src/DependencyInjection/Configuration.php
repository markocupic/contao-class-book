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

namespace Markocupic\ContaoClassBook\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public const ROOT_KEY = 'markocupic_contao_class_book';

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder(self::ROOT_KEY);
        $treeBuilder->getRootNode()
            ->children()
            ->arrayNode('template_paths')
            ->info('Folders with templates (YAML files) the members may import, in addition to the ones of the bundle. A file with the name of a bundled template replaces it.')
            ->example(['%kernel.project_dir%/config/class-book'])
            ->scalarPrototype()->end()
            ->defaultValue([])
            ->end()
            ->scalarNode('avatar_folder')
            ->info('The folder for the profile pictures of the members, relative to the upload path of Contao (contao.upload_path, "files"). Without a folder there are no profile pictures.')
            ->example('class-book/avatars')
            ->defaultValue('')
            ->validate()
            ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || 1 === preg_match('~^/|\\\\|(^|/)\.\.?(/|$)~', $value))
            ->thenInvalid('The folder must be a path relative to the upload path of Contao, e.g. "class-book/avatars".')
            ->end()
            ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
