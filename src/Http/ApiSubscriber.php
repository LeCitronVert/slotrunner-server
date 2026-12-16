<?php

namespace App\Http;

use App\Entity\Player;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/** Front door of the API: size and format of requests, the per-address limit, and errors that say nothing about the server. */
final class ApiSubscriber implements EventSubscriberInterface
{
    private const MAX_BODY = 32 * 1024;

    public function __construct(private readonly Limits $limits, private readonly LoggerInterface $logger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // Before the firewall (priority 8): a flood of bad tokens costs no query.
        return [KernelEvents::REQUEST => ['onRequest', 16], KernelEvents::EXCEPTION => ['onException', 0], KernelEvents::RESPONSE => 'onResponse'];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $this->limits->address('ip', $request);

        if ((int) $request->headers->get('Content-Length', '0') > self::MAX_BODY || strlen($request->getContent()) > self::MAX_BODY) {
            throw new ApiError('too_large', 413);
        }
        if ('' !== $request->getContent() && 'json' !== $request->getContentTypeFormat()) {
            throw new ApiError('json_expected', 415);
        }
    }

    public function onException(ExceptionEvent $event): void
    {
        $e = $event->getThrowable();
        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
        $code = match (true) {
            $e instanceof ApiError => $e->errorCode,
            401 === $status => 'unauthorized',
            403 === $status => 'forbidden',
            404 === $status => 'not_found',
            405 === $status => 'method_not_allowed',
            422 === $status || 400 === $status => 'invalid',
            $status < 500 => 'refused',
            default => 'server_error',
        };
        if ($status >= 500) {
            $this->logger->critical($e->getMessage(), ['exception' => $e]);
        }
        $event->setResponse(new JsonResponse(['error' => $code], $status, $e instanceof HttpExceptionInterface ? $e->getHeaders() : []));
        $event->allowCustomResponseCode();
    }

    public function onResponse(ResponseEvent $event): void
    {
        $event->getResponse()->headers->add([
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store', 'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        ]);
    }
}
