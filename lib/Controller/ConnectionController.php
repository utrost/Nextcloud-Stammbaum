<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Controller;

use OCA\Stammbaum\Service\IntegrationConnections;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\Attribute\{NoAdminRequired, NoCSRFRequired};
use OCP\{IRequest, IUserSession};
use Psr\Log\LoggerInterface;

final class ConnectionController extends SessionApiController
{
    protected const FAILURE = [
        'error' => 'connection_error',
        'message' => 'Connections could not be loaded. Try again.',
    ];
    protected const INCLUDE_DETAILS = false;

    public function __construct(
        string $appName,
        IRequest $request,
        IUserSession $session,
        private IntegrationConnections $connections,
        LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request, $session, $logger);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(string $tree, int $page = 0): Response
    {
        return $this->respond(fn($actor) => $this->connections->list($tree, $actor, $page));
    }

    #[NoAdminRequired]
    public function refresh(string $tree, string $kind, string $id): Response
    {
        return $this->respond(fn($actor) => $this->connections->refresh($tree, $actor, $kind, $id));
    }

    #[NoAdminRequired]
    public function unlink(string $tree, string $kind, string $id): Response
    {
        return $this->respond(fn($actor) => $this->connections->unlink($tree, $actor, $kind, $id));
    }

    #[NoAdminRequired]
    public function acknowledgeEtag(string $tree, string $kind, string $id): Response
    {
        return $this->respond(
            fn($actor) => $this->connections->acknowledgeEtag(
                $tree,
                $actor,
                $kind,
                $id,
                $this->request->getParams(),
            ),
        );
    }

    #[NoAdminRequired]
    public function observeEtag(string $tree, string $kind, string $id): Response
    {
        return $this->respond(
            fn($actor) => $this->connections->observeEtag(
                $tree,
                $actor,
                $kind,
                $id,
                $this->request->getParams(),
            ),
        );
    }

    #[NoAdminRequired]
    public function reviewRemoval(string $tree, string $kind, string $id): Response
    {
        return $this->respond(fn($actor) => $this->connections->reviewRemoval($tree, $actor, $kind, $id));
    }

    #[NoAdminRequired]
    public function completeRemoval(string $tree, string $kind, string $id): Response
    {
        return $this->respond(
            fn($actor) => $this->connections->completeRemoval(
                $tree,
                $actor,
                $kind,
                $id,
                $this->request->getParams(),
            ),
        );
    }
}
