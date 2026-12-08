<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Command;

use JsonException;
use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\IbexaMenus\Exchange\ImportAction;
use Masilia\IbexaMenus\Exchange\MenuImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** @internal */
#[AsCommand(name: 'masilia:menus:import', description: 'Create or update the menus of a file made by masilia:menus:export.')]
final class MenusImportCommand extends Command
{
    public function __construct(private readonly MenuImporter $importer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'The file to read (masilia-menus/1)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Check the file and say what would change, write nothing')
            ->addOption('strict', null, InputOption::VALUE_NONE, 'If one menu cannot be imported, import none of them (without it, the others are imported)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $file = (string) $input->getArgument('file');
        $json = is_file($file) ? file_get_contents($file) : false;
        if ($json === false) {
            $io->error(sprintf('The file "%s" cannot be read.', $file));

            return Command::FAILURE;
        }

        try {
            $data = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
            if (!\is_array($data)) {
                throw new JsonException('The file does not hold an object.');
            }
            $report = $this->importer->import($data, $input->getOption('dry-run') === true, $input->getOption('strict') === true);
        } catch (JsonException $e) {
            $io->error(sprintf('"%s" is not JSON: %s', $file, $e->getMessage()));

            return Command::FAILURE;
        } catch (InvalidMenu $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        foreach ($report->outcomes as $outcome) {
            $verb = $report->dryRun && \in_array($outcome->action, [ImportAction::Created, ImportAction::Updated], true) ? 'would be '.$outcome->action->value : $outcome->action->value;
            if ($outcome->action !== ImportAction::Unchanged || $output->isVerbose()) {
                $io->writeln(sprintf(' %s: %s', $outcome->name, $verb));
            }
            foreach ($outcome->problems as $problem) {
                $io->writeln('   <error>'.$problem.'</error>');
            }
        }

        $summary = sprintf('%d menus, %d changes', \count($report->outcomes), $report->changes());
        if ($report->failed()) {
            $io->error(sprintf('%s; %d menu(s) could not be imported%s.', $summary, $report->count(ImportAction::Failed), $report->count(ImportAction::Skipped) > 0 ? ', and the others were left alone (--strict)' : ''));

            return Command::FAILURE;
        }
        $io->success($summary.($report->dryRun ? ' (dry run: nothing was written).' : '.'));

        return Command::SUCCESS;
    }
}
