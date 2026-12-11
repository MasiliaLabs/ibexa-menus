<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\Command;

use Masilia\IbexaMenus\Exchange\MenuChecker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** @internal */
#[AsCommand(name: 'masilia:menus:check', description: 'Check the stored menus and items (sites of the menus, content ids, missing contents, old names); --fix repairs what can be.')]
final class MenusCheckCommand extends Command
{
    public function __construct(private readonly MenuChecker $checker)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('fix', null, InputOption::VALUE_NONE, 'Write content_id of the rows where it is empty or wrong (the address of the item says which), give the menus of before the scopes their site, and the roots that follow from the scopes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $result = $this->checker->check($input->getOption('fix') === true);

        $blocking = 0;
        foreach ($result['findings'] as $finding) {
            $io->writeln(sprintf(' [%s] menu %d: %s%s', $finding->blocking ? 'error' : 'info', $finding->menuId, $finding->message, $finding->fixable ? ($input->getOption('fix') === true ? ' (fixed)' : ' (--fix repairs it)') : ''));
            if ($finding->blocking && !($finding->fixable && $input->getOption('fix') === true)) {
                ++$blocking;
            }
        }

        if ($blocking > 0) {
            $io->error(sprintf('%d item(s) need attention.', $blocking));

            return Command::FAILURE;
        }
        $io->success($result['fixed'] > 0 ? sprintf('%d item(s) repaired.', $result['fixed']) : 'The menus and their items are consistent.');

        return Command::SUCCESS;
    }
}
