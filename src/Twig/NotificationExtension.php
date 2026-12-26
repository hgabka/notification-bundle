<?php

namespace Hgabka\NotificationBundle\Twig;

use DateTimeInterface;
use Hgabka\NotificationBundle\Store\NotificationStore;
use Hgabka\NotificationBundle\Type\NotificationTypes;
use IntlDateFormatter;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

final readonly class NotificationExtension
{
    public function __construct(
        private NotificationStore $store,
        private CurrentUser $currentUser,
        private UrlGeneratorInterface $urls,
        private NotificationTypes $types,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * With the month written out, in the order of the language: "2026. december 1. 10:00".
     */
    #[AsTwigFilter('hg_notification_date')]
    public function date(DateTimeInterface $date, string $locale): string
    {
        return (string) IntlDateFormatter::formatObject($date, [IntlDateFormatter::LONG, IntlDateFormatter::SHORT], $locale);
    }

    /**
     * The bell as an item of a navigation list. It is on every admin page, so it never breaks one: without the routes
     * or the tables it is simply not there.
     */
    #[AsTwigFunction('hgabka_notification_bell', needsEnvironment: true, isSafe: ['html'])]
    public function bell(Environment $twig): string
    {
        $user = $this->currentUser->get();
        if (null === $user) {
            return '';
        }

        try {
            $muted = $this->types->muted($user[0]);

            return $twig->render('@HgabkaNotification/_bell.html.twig', [
                'url' => $this->urls->generate('hgabka_notification_menu'),
                'notifications' => $this->store->find($user[0], $user[1], true, 10, null, $muted),
                'unread' => $this->store->countUnread($user[0], $user[1], $muted),
            ]);
        } catch (Throwable $e) {
            $this->logger?->warning('The bell of the notifications cannot be shown: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return '';
        }
    }
}
