<?php

namespace app\command;

use app\model\VipUser;
use app\tenant\SplitClubMongoResolver;
use app\tenant\TenantContext;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand('tenant:resolve', 'Resolve a club Mongo shard target')]
class TenantResolveCommand extends Command
{
    protected function configure(): void
    {
        $this->addArgument('clubId', InputArgument::REQUIRED, 'Club ID');
        $this->addArgument('collection', InputArgument::OPTIONAL, 'Base collection name', 'vip_user');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $clubId = (int)$input->getArgument('clubId');
        $collection = (string)$input->getArgument('collection');

        try {
            $target = (new SplitClubMongoResolver())->resolve($clubId, $collection);
            $payload = $target->toArray();

            if ($collection === 'vip_user') {
                $payload['modelCollection'] = TenantContext::runWithClub($clubId, static function (): string {
                    return (new VipUser())->getTable();
                });
            }

            $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $output->writeln($json !== false ? $json : '{}');
            return self::SUCCESS;
        } catch (Throwable $throwable) {
            $output->writeln(sprintf('<error>%s</error>', $throwable->getMessage()));
            return self::FAILURE;
        }
    }
}
