<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMenus\EventListener;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The writes of the menus API (the routes "masilia.ibexa_menus.api.*") are made by the scripts of the admin page, with the CSRF token of the
 * admin (the one of the REST API of Ibexa) in the X-CSRF-Token header. A write without a valid token is refused before the controller runs.
 *
 * @internal
 */
final readonly class CsrfTokenSubscriber implements EventSubscriberInterface
{
    public const string HEADER = 'X-CSRF-Token';

    public const string ROUTE_PREFIX = 'masilia.ibexa_menus.api.';

    public function __construct(
        private CsrfTokenManagerInterface $tokens,
        #[Autowire(param: 'ibexa.rest.csrf_token_intention')]
        private string $intention,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => 'onController'];
    }

    public function onController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');
        if (!\is_string($route) || !str_starts_with($route, self::ROUTE_PREFIX) || \in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        $value = (string) $request->headers->get(self::HEADER, '');
        if ($value !== '' && $this->tokens->isTokenValid(new CsrfToken($this->intention, $value))) {
            return;
        }

        $refusal = new JsonResponse(['error' => ['code' => 'csrf', 'message' => 'The CSRF token is missing or not valid: reload the page.'], 'problems' => []], Response::HTTP_FORBIDDEN);
        $event->setController(static fn (): Response => $refusal);
    }
}
