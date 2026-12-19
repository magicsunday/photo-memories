<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Unit\Command;

use MagicSunday\Memories\Command\MemoriesCurateCommand;
use MagicSunday\Memories\Command\MemoriesCurateVacationCommand;
use MagicSunday\Memories\Test\Support\CreatesCurateCommandFixtures;
use MagicSunday\Memories\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(MemoriesCurateVacationCommand::class)]
final class MemoriesCurateVacationCommandTest extends TestCase
{
    use CreatesCurateCommandFixtures;

    private const array CLUSTER_GROUP_MAP = [
        'vacation'       => 'travel_and_places',
        'year_in_review' => 'time_and_basics',
        'person_cohort'  => 'people_and_moments',
        'holiday_event'  => 'city_and_events',
    ];

    private const array CLUSTER_GROUP_ALIAS_MAP = [
        'vacation' => 'travel_and_places',
        'people'   => 'people_and_moments',
        'events'   => 'city_and_events',
    ];

    #[Test]
    public function itWarnsAndDelegatesToTheCurateCommand(): void
    {
        $curateCommand = $this->createCurateCommand();

        $captured = [];
        $curateCommand->setCode(static function (InputInterface $input, OutputInterface $output) use (&$captured): int {
            $captured = [
                'types'   => $input->getOption('types'),
                'path'    => $input->getArgument('path'),
                'dry-run' => $input->getOption('dry-run'),
            ];

            return Command::SUCCESS;
        });

        $aliasCommand = new MemoriesCurateVacationCommand($curateCommand);
        $tester       = new CommandTester($aliasCommand);

        $status = $tester->execute([
            'path'      => '/data/media/custom',
            '--dry-run' => true,
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame(['vacation'], $captured['types']);
        self::assertTrue($captured['dry-run']);
        self::assertSame('/data/media/custom', $captured['path']);
        self::assertStringContainsString('ist veraltet', $tester->getDisplay());
    }

    #[Test]
    public function itOverridesProvidedTypesWithVacation(): void
    {
        $curateCommand = $this->createCurateCommand();

        $capturedTypes = null;
        $curateCommand->setCode(static function (InputInterface $input, OutputInterface $output) use (&$capturedTypes): int {
            $capturedTypes = $input->getOption('types');

            return Command::SUCCESS;
        });

        $aliasCommand = new MemoriesCurateVacationCommand($curateCommand);
        $tester       = new CommandTester($aliasCommand);

        $tester->execute([
            '--types' => ['people'],
        ]);

        self::assertSame(['vacation'], $capturedTypes);
    }

    private function createCurateCommand(): MemoriesCurateCommand
    {
        return $this->createCurateCommandFixture(self::CLUSTER_GROUP_MAP, self::CLUSTER_GROUP_ALIAS_MAP, $this->getExistingMediaPath());
    }

    private function getExistingMediaPath(): string
    {
        return __DIR__;
    }
}
