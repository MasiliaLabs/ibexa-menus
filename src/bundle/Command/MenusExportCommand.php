<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Command;

use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\IbexaMenus\Exchange\MenuExporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** @internal */
#[AsCommand(name: 'masilia:menus:export', description: 'Write the menus to a file (masilia-menus/1) that masilia:menus:import reads, on this environment or another.')]
final class MenusExportCommand extends Command
{
    public function __construct(
        private readonly MenuExporter $exporter,
        private readonly MenuService $menus,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('menu', 'm', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A menu to export, by id or remote id (repeat for several); all of them when left out')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'The file to write; the JSON goes to the output when left out');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $errors = $output instanceof ConsoleOutputInterface ? new SymfonyStyle($input, $output->getErrorOutput()) : $io;

        try {
            $result = $this->exporter->export($this->ids((array) $input->getOption('menu')));
        } catch (MenuNotFound $e) {
            $errors->error($e->getMessage());

            return Command::FAILURE;
        }

        $json = json_encode($result->document, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)."\n";
        $file = $input->getOption('output');
        if (\is_string($file) && $file !== '') {
            if (@file_put_contents($file, $json) === false) {
                $errors->error(sprintf('The file "%s" cannot be written.', $file));

                return Command::FAILURE;
            }
            $io->success(sprintf('%d menu(s) written to %s.', \count((array) $result->document['menus']), $file));
        } else {
            $output->write($json);
        }
        foreach ($result->warnings as $warning) {
            $errors->warning($warning);
        }

        return Command::SUCCESS;
    }

    /**
     * @param array<mixed> $wanted
     *
     * @return list<int>|null
     *
     * @throws MenuNotFound
     */
    private function ids(array $wanted): ?array
    {
        if ($wanted === []) {
            return null;
        }
        $all = $this->menus->listMenus();
        $ids = [];
        foreach ($wanted as $menu) {
            $menu = (string) $menu;
            $found = array_values(array_filter($all, static fn (Menu $candidate): bool => (string) $candidate->id === $menu || $candidate->remoteId === $menu));
            if ($found === []) {
                throw new MenuNotFound(sprintf('There is no menu with the id or remote id "%s".', $menu));
            }
            $ids[] = $found[0]->id;
        }

        return array_values(array_unique($ids));
    }
}
