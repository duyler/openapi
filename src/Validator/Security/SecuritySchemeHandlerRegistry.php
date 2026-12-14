<?php

declare(strict_types=1);

namespace Duyler\OpenApi\Validator\Security;

use Duyler\OpenApi\Schema\Model\SecurityScheme;
use Duyler\OpenApi\Validator\PregExecutor;
use Duyler\OpenApi\Validator\Security\Internal\ApiKeyHandler;
use Duyler\OpenApi\Validator\Security\Internal\ApiKeyValidator;
use Duyler\OpenApi\Validator\Security\Internal\BasicAuthHandler;
use Duyler\OpenApi\Validator\Security\Internal\BearerAuthHandler;
use Duyler\OpenApi\Validator\Security\Internal\BearerAuthValidator;
use Duyler\OpenApi\Validator\Security\Internal\BearerPresenceValidator;
use Duyler\OpenApi\Validator\Security\Internal\DigestAuthHandler;
use Duyler\OpenApi\Validator\Security\Internal\MutualTlsHandler;
use Duyler\OpenApi\Validator\Security\Internal\OAuth2Handler;
use Duyler\OpenApi\Validator\Security\Internal\OpenIdConnectHandler;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final readonly class SecuritySchemeHandlerRegistry
{
    /**
     * @param list<SecuritySchemeHandlerInterface> $handlers
     */
    public function __construct(
        private readonly array $handlers = [],
    ) {}

    public static function buildIn(PregExecutor $pregExecutor, ?LoggerInterface $logger = null): self
    {
        $logger ??= new NullLogger();

        return new self([
            new BasicAuthHandler($pregExecutor),
            new DigestAuthHandler($pregExecutor),
            new BearerAuthHandler(new BearerAuthValidator($pregExecutor)),
            new ApiKeyHandler(new ApiKeyValidator()),
            new MutualTlsHandler($logger),
            new OAuth2Handler(new BearerPresenceValidator($pregExecutor, $logger)),
            new OpenIdConnectHandler(new BearerPresenceValidator($pregExecutor, $logger)),
        ]);
    }

    public function with(SecuritySchemeHandlerInterface $handler): self
    {
        return new self([$handler, ...$this->handlers]);
    }

    public function withBase(self $base): self
    {
        return new self([...$this->handlers, ...$base->handlers]);
    }

    public function findSupporting(SecurityScheme $scheme): ?SecuritySchemeHandlerInterface
    {
        foreach ($this->handlers as $handler) {
            if ($handler->supports($scheme)) {
                return $handler;
            }
        }

        return null;
    }

    /**
     * @return list<SecuritySchemeHandlerInterface>
     */
    public function all(): array
    {
        return $this->handlers;
    }
}
