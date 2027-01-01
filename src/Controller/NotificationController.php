<?php

namespace Hgabka\NotificationBundle\Controller;

use Hgabka\NotificationBundle\Security\RouteAccess;
use Hgabka\NotificationBundle\Store\NotificationStore;
use Hgabka\NotificationBundle\Twig\CurrentUser;
use Hgabka\NotificationBundle\Type\NotificationTypes;
use Sonata\AdminBundle\Templating\TemplateRegistryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

use function in_array;
use function is_string;

/**
 * Everyone works on what is addressed to them: the store filters by the user, there is nothing else to grant.
 */
#[AsController]
final readonly class NotificationController
{
    public const string TOKEN = 'hg_notification';

    public function __construct(
        private NotificationStore $store,
        private CurrentUser $currentUser,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
        #[Autowire(service: 'sonata.admin.global_template_registry')]
        private TemplateRegistryInterface $templates,
        private NotificationTypes $types,
        private RouteAccess $access,
    ) {
    }

    public function list(Request $request): Response
    {
        [$user, $roles] = $this->user();
        $all = $request->query->getBoolean('all');

        return new Response($this->twig->render('@HgabkaNotification/list.html.twig', [
            'base_template' => $this->templates->getTemplate('layout'),
            'notifications' => $this->access->withoutForbidden($this->store->find($user, $roles, !$all, 200)),
            'all' => $all,
            'muted' => $this->types->muted($user),
            'unmutable' => $this->types->unmutable(),
            'types' => $this->types->offered($user, $roles),
        ]));
    }

    /**
     * The content of the bell, asked for by the page from time to time.
     */
    public function menu(): Response
    {
        [$user, $roles] = $this->user();
        $muted = $this->types->muted($user);

        return new Response($this->twig->render('@HgabkaNotification/_menu.html.twig', [
            'notifications' => $this->store->find($user, $roles, true, 10, null, $muted),
            'unread' => $this->store->countUnread($user, $roles, $muted),
        ]), headers: ['Cache-Control' => 'no-store']);
    }

    /**
     * Marks it read and goes where it can be handled.
     */
    public function open(int $id): Response
    {
        [$user, $roles] = $this->user();
        $notification = $this->store->find($user, $roles, false, 1, $id)[0] ?? throw new NotFoundHttpException();
        $this->store->markRead($id, $user);

        if (null !== $notification->route && $this->access->isAllowed($notification->route)) {
            try {
                return new RedirectResponse($this->urls->generate($notification->route, $notification->routeParameters));
            } catch (RoutingException) {
                // the page is gone since: the list still says what happened
            }
        }

        return new RedirectResponse($this->urls->generate('hgabka_notification_list'));
    }

    /**
     * For what has nowhere to go to.
     */
    public function read(Request $request, int $id): Response
    {
        [$user, $roles] = $this->user();
        $this->checkToken($request);
        if ([] === $this->store->find($user, $roles, false, 1, $id)) {
            throw new NotFoundHttpException();
        }
        $this->store->markRead($id, $user);

        return new RedirectResponse($this->urls->generate('hgabka_notification_list'));
    }

    public function readAll(Request $request): Response
    {
        [$user, $roles] = $this->user();
        $this->checkToken($request);
        $this->store->markAllRead($user, $roles);

        return new RedirectResponse($this->urls->generate('hgabka_notification_list'));
    }

    public function resolve(Request $request, int $id): Response
    {
        [$user, $roles] = $this->user();
        $this->checkToken($request);
        if ([] === $this->store->find($user, $roles, true, 1, $id)) {
            throw new NotFoundHttpException();
        }
        $this->store->resolveById($id);

        return new RedirectResponse($this->urls->generate('hgabka_notification_list'));
    }

    /**
     * No more of the kind of this notification.
     */
    public function mute(Request $request, int $id): Response
    {
        return $this->setMuted($request, $id, true);
    }

    public function unmute(Request $request, int $id): Response
    {
        return $this->setMuted($request, $id, false);
    }

    /**
     * The settings: the checked types are told, the others of the offered ones are muted.
     */
    public function types(Request $request): Response
    {
        [$user, $roles] = $this->user();
        $this->checkToken($request);
        $wanted = array_filter($request->request->all('types'), is_string(...));
        $unmutable = $this->types->unmutable();
        foreach (array_keys($this->types->offered($user, $roles)) as $type) {
            // a number as an array key is an integer
            $type = (string) $type;
            if (!in_array($type, $unmutable, true)) {
                $this->store->setMuted($user, $type, !in_array($type, $wanted, true));
            }
        }

        return new RedirectResponse($this->urls->generate('hgabka_notification_list'));
    }

    private function setMuted(Request $request, int $id, bool $muted): Response
    {
        [$user, $roles] = $this->user();
        $this->checkToken($request);
        $notification = $this->store->find($user, $roles, false, 1, $id)[0] ?? throw new NotFoundHttpException();
        if (!in_array($notification->type, $this->types->unmutable(), true)) {
            $this->store->setMuted($user, $notification->type, $muted);
        }

        return new RedirectResponse($this->urls->generate('hgabka_notification_list'));
    }

    /**
     * @throws AccessDeniedException
     *
     * @return array{string, list<string>}
     */
    private function user(): array
    {
        return $this->currentUser->get() ?? throw new AccessDeniedException();
    }

    private function checkToken(Request $request): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken(self::TOKEN, (string) $request->request->get('_token')))) {
            throw new AccessDeniedException('The token is not valid.');
        }
    }
}
