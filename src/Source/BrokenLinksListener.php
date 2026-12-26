<?php

namespace Hgabka\NotificationBundle\Source;

use Hgabka\NodeBundle\LinkCheck\BrokenLink;
use Hgabka\NodeBundle\LinkCheck\LinksCheckedEvent;
use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\NotifierInterface;
use Hgabka\NotificationBundle\Notify\Severity;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * The broken links of the content (hgabka/node-bundle): one notification, unread again when the list changes, closed
 * when there is none.
 */
final readonly class BrokenLinksListener
{
    /**
     * @param list<string> $users
     */
    public function __construct(
        private NotifierInterface $notifier,
        #[Autowire('%hgabka_notification.links.role%')]
        private ?string $role = null,
        #[Autowire('%hgabka_notification.links.users%')]
        private array $users = [],
    ) {
    }

    #[AsEventListener]
    public function __invoke(LinksCheckedEvent $event): void
    {
        if ([] === $event->broken) {
            $this->notifier->resolve('links.broken');

            return;
        }

        $links = array_map(static fn (BrokenLink $link): string => $link->place->type . '|' . $link->place->label . '|' . $link->link, $event->broken);
        sort($links);

        $this->notifier->notify(new Notice(
            key: 'links.broken',
            title: 'hg_notification.source.links',
            // %state% is not in the text: it tells apart two lists of the same length
            params: ['%links%' => count($links), '%state%' => sha1(implode("\n", $links))],
            severity: Severity::Warning,
            route: 'HgabkaNodeBundle_broken_links',
            role: $this->role,
            recipients: $this->users,
            type: 'links',
            standing: true,
        ));
    }
}
