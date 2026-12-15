<?php

namespace App\Twig;

use App\EventListener\SecurityHeadersListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** csp_nonce(): the nonce of the current response, for the rare inline script that needs one. */
final class CspExtension extends AbstractExtension
{
    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [new TwigFunction('csp_nonce', $this->nonce(...))];
    }

    public function nonce(): string
    {
        $nonce = $this->requestStack->getMainRequest()?->attributes->get(SecurityHeadersListener::NONCE_ATTRIBUTE);

        return \is_string($nonce) ? $nonce : '';
    }
}
