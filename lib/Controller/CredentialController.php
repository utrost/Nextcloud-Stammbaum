<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Controller;

use OCA\Stammbaum\Service\ToolCredentials;
use OCP\AppFramework\Http\Attribute\{NoAdminRequired, NoCSRFRequired, PasswordConfirmationRequired};
use OCP\AppFramework\Http\Response;
use OCP\{IRequest, IUserSession};
use Psr\Log\LoggerInterface;

final class CredentialController extends SessionApiController
{
    protected const FAILURE = ['error' => 'server_error'];
    protected const BROWSER_ONLY = true;

    public function __construct(
        string $appName,
        IRequest $request,
        IUserSession $session,
        private ToolCredentials $credentials,
        LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request, $session, $logger);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): Response
    {
        return $this->respond(fn($actor) => ['items' => $this->credentials->list($actor)]);
    }

    #[NoAdminRequired]
    #[PasswordConfirmationRequired]
    public function issue(): Response
    {
        return $this->respond(
            fn($actor) => $this->credentials->issue($actor, [
                'label' => $this->request->getParam('label'),
                'scopes' => $this->request->getParam('scopes'),
                'treeIds' => $this->request->getParam('treeIds'),
                'expiresInDays' => $this->request->getParam('expiresInDays'),
                'requestId' => $this->request->getParam('requestId'),
            ]),
            201,
        );
    }

    #[NoAdminRequired]
    public function revoke(string $id): Response
    {
        return $this->respond(function ($actor) use ($id) {
            $this->credentials->revoke($actor, $id);
            return ['ok' => true];
        });
    }

    #[NoAdminRequired]
    public function revokeAll(): Response
    {
        return $this->respond(function ($actor) {
            $this->credentials->revokeAll($actor);
            return ['ok' => true];
        });
    }
}
