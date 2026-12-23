<?php

namespace Hgabka\NotificationBundle\Controller;

use Hgabka\NotificationBundle\Store\NotificationStore;
use Hgabka\NotificationBundle\Twig\CurrentUser;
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
    ) {
    }

    public function list(Request $request): Response
    {
        [$user, $roles] = $this->user();
        $all = $request->query->getBoolean('all');

        return new Response($this->twig->render('@HgabkaNotification/list.html.twig', [
            'base_template' => $this->templates->getTemplate('layout'),
            'notifications' => $this->store->find($user, $roles, !$all, 200),
            'all' => $all,
        ]));
    }

    /**
     * The content of the bell, asked for by the page from time to time.
     */
    public function menu(): Response
    {
        [$user, $roles] = $this->user();

        return new Response($this->twig->render('@HgabkaNotification/_menu.html.twig', [
            'notifications' => $this->store->find($user, $roles, true, 10),
            'unread' => $this->store->countUnread($user, $roles),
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

        if (null !== $notification->route) {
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
