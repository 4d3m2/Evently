<?php

namespace App\EventListener;

use App\Security\ContentSecurityPolicy;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Creates one random nonce per request and adds the security headers to every main response
 * (pages, redirects and error pages alike).
 */
final class SecurityHeadersListener
{
    public const NONCE_ATTRIBUTE = '_csp_nonce';

    // High priority: the nonce must exist before routing, security and the controller run.
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 256)]
    public function onRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getRequest()->attributes->set(self::NONCE_ATTRIBUTE, base64_encode(random_bytes(16)));
        }
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $nonce = $event->getRequest()->attributes->get(self::NONCE_ATTRIBUTE);
        $headers = $event->getResponse()->headers;

        if ($event->getRequest()->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=86400');
        }
        // No nonce (should not happen) means a policy without one: scripts fail closed.
        $headers->set('Content-Security-Policy', ContentSecurityPolicy::build(\is_string($nonce) ? $nonce : null));
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY'); // legacy twin of frame-ancestors 'none'
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Cross-Origin-Resource-Policy', 'same-origin');
    }
}
