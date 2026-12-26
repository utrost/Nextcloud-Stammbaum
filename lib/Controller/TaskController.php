<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Controller;
use OCA\Stammbaum\Service\ResearchTasks;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\Attribute\{NoAdminRequired, NoCSRFRequired};
use OCP\{IRequest, IUserSession};
use Psr\Log\LoggerInterface;

final class TaskController extends SessionApiController
{
    protected const FAILURE = [
        'error' => 'task_error',
        'message' => 'This task could not be processed. Refresh and try again.',
    ];
    protected const INCLUDE_DETAILS = false;

    public function __construct(
        string $appName,
        IRequest $request,
        IUserSession $session,
        private ResearchTasks $tasks,
        LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request, $session, $logger);
    }
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function collections(int $page = 0): Response
    {
        return $this->respond(fn($a) => $this->tasks->collections($a, $page));
    }
    #[NoAdminRequired]
    public function review(string $tree): Response
    {
        $b = $this->request->getParams();
        return $this->respond(fn($a) => $this->tasks->review($tree, $a, $b));
    }
    #[NoAdminRequired]
    public function reserve(string $tree): Response
    {
        $b = $this->request->getParams();
        return $this->respond(fn($a) => $this->tasks->reserve($tree, $a, $b), 201);
    }
    #[NoAdminRequired]
    public function complete(string $tree, string $id): Response
    {
        return $this->respond(fn($a) => $this->tasks->complete($tree, $a, $id));
    }
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(string $tree): Response
    {
        $type = $this->request->getParam('sourceType', 'person');
        $person = $this->request->getParam('person', '');
        $id = $this->request->getParam('sourceId', $person);
        return $this->respond(
            fn($a) => $this->tasks->list($tree, $a, is_string($id) ? $id : '', is_string($type) ? $type : ''),
        );
    }
}
