<?php

namespace Hgabka\NotificationBundle\Command;

use Doctrine\DBAL\Exception;
use Hgabka\NotificationBundle\Store\NotificationStore;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'hgabka:notifications:prune', description: 'Deletes the old notifications')]
#[AsCronJob(schedule: '@daily', description: 'hg_notification.cron.prune', title: 'hg_notification.cron.prune_title')]
final class PruneCommand
{
    public function __construct(
        private readonly NotificationStore $store,
        private readonly ClockInterface $clock,
        #[Autowire('%hgabka_notification.retention_days%')]
        private readonly int $days,
    ) {
    }

    /**
     * @throws Exception
     */
    public function __invoke(SymfonyStyle $io): int
    {
        $count = $this->store->prune($this->clock->now()->modify(sprintf('-%d days', $this->days)));
        $io->success(sprintf('Deleted notifications: %d', $count));

        return Command::SUCCESS;
    }
}
