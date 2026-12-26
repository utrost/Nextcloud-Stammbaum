<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Controller;
use OCA\Stammbaum\Service\Exports;
use OCP\AppFramework\Http\{DataDownloadResponse, Response};
use OCP\AppFramework\Http\Attribute\{NoAdminRequired, NoCSRFRequired};
use OCP\{IRequest, IUserSession};
use Psr\Log\LoggerInterface;
final class ExportController extends SessionApiController
{
    protected const FAILURE = [
        'error' => 'export_error',
        'message' => 'Export could not be processed. Review and create a new export.',
    ];

    public function __construct(
        string $appName,
        IRequest $request,
        IUserSession $session,
        private Exports $exports,
        LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request, $session, $logger);
    }
    #[NoAdminRequired]
    public function preview(string $tree, array $options = []): Response
    {
        return $this->respond(fn($a) => $this->exports->preview($tree, $a, $options));
    }
    #[NoAdminRequired]
    public function create(string $tree): Response
    {
        $b = [];
        foreach (['options', 'revision', 'membershipRevision', 'acknowledged', 'requestId'] as $k) {
            $b[$k] = $this->request->getParam($k);
        }
        return $this->respond(fn($a) => $this->exports->create($tree, $a, $b), 201);
    }
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(string $tree, int $page = 0): Response
    {
        return $this->respond(fn($a) => $this->exports->list($tree, $a, $page));
    }
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function show(string $tree, string $id): Response
    {
        return $this->respond(fn($a) => $this->exports->get($tree, $id, $a));
    }
    #[NoAdminRequired]
    public function cancel(string $tree, string $id): Response
    {
        return $this->respond(fn($a) => $this->exports->cancel($tree, $id, $a));
    }
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function download(string $tree, string $id, string $part): Response
    {
        return $this->respond(function ($a) use ($tree, $id, $part) {
            $d = $this->exports->download($tree, $id, $a, $part);
            $r = new DataDownloadResponse($d['bytes'], $d['name'], $d['mime']);
            $r->addHeader('Content-Security-Policy', "default-src 'none'; sandbox");
            return $r;
        });
    }
}
