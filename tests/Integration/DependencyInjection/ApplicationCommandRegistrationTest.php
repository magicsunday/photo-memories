<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Integration\DependencyInjection;

use MagicSunday\Memories\Application;
use MagicSunday\Memories\Command\ClusterCommand;
use MagicSunday\Memories\Command\IndexCommand;
use MagicSunday\Memories\DependencyInjection\Compiler\DuplicateParameterGuardCompilerPass;
use MagicSunday\Memories\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;

use function array_map;
use function dirname;

#[CoversNothing]
final class ApplicationCommandRegistrationTest extends TestCase
{
    public function testTheProductionContainerRegistersTheApplicationCommands(): void
    {
        $root = dirname(__DIR__, 3);

        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', $root);
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.debug', false);

        $loader = new YamlFileLoader($container, new FileLocator($root . '/config'));
        $loader->load('services.yaml');
        $container->register(SymfonyStyle::class)->setPublic(true)->setSynthetic(true);
        $container->addCompilerPass(new DuplicateParameterGuardCompilerPass());
        $container->compile();

        $commands = $container->getDefinition(Application::class)->getArgument(0);

        self::assertInstanceOf(TaggedIteratorArgument::class, $commands);

        $serviceIds = array_map(static fn (Reference $reference): string => (string) $reference, $commands->getValues());

        self::assertContains(IndexCommand::class, $serviceIds);
        self::assertContains(ClusterCommand::class, $serviceIds);
    }
}
