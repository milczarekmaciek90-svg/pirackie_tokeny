<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class LocaleSubscriber implements EventSubscriberInterface
{
    /** @param list<string> $supportedLocales */
    public function __construct(
        private readonly array $supportedLocales = ['pl', 'en', 'uk'],
        private readonly string $defaultLocale = 'pl',
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => [['onKernelRequest', 20]],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$request->hasPreviousSession()) {
            $request->setLocale($this->defaultLocale);
            return;
        }

        $locale = $request->getSession()->get('_locale');
        if (is_string($locale) && in_array($locale, $this->supportedLocales, true)) {
            $request->setLocale($locale);
        } else {
            $request->setLocale($this->defaultLocale);
        }
    }
}
