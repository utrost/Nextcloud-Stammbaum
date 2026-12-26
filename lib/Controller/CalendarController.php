<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Controller;
use OCA\Stammbaum\Service\CalendarAppointments;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\Attribute\{NoAdminRequired, NoCSRFRequired};
use OCP\{IRequest, IUserSession};
use Psr\Log\LoggerInterface;

final class CalendarController extends SessionApiController
{
    protected const FAILURE = [
        'error' => 'calendar_error',
        'message' => 'This calendar event could not be processed. Refresh and try again.',
    ];
    protected const INCLUDE_DETAILS = false;

    public function __construct(
        string $appName,
        IRequest $request,
        IUserSession $session,
        private CalendarAppointments $appointments,
        LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request, $session, $logger);
    }
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function collections(int $page = 0): Response
    {
        return $this->respond(fn($a) => $this->appointments->collections($a, $page));
    }
    #[NoAdminRequired]
    public function review(string $tree): Response
    {
        return $this->respond(fn($a) => $this->appointments->review($tree, $a, $this->request->getParams()));
    }
    #[NoAdminRequired]
    public function create(string $tree): Response
    {
        return $this->respond(
            fn($a) => $this->appointments->create($tree, $a, $this->request->getParams()),
            201,
        );
    }
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(string $tree): Response
    {
        $person = $this->request->getParam('person', '');
        $type = $this->request->getParam('sourceType', 'person');
        $id = $this->request->getParam('sourceId', $person);
        return $this->respond(
            fn($a) => $this->appointments->list(
                $tree,
                $a,
                is_string($id) ? $id : '',
                is_string($type) ? $type : '',
            ),
        );
    }
    #[NoAdminRequired]
    public function unlink(string $tree, string $id): Response
    {
        return $this->respond(fn($a) => $this->appointments->unlink($tree, $a, $id));
    }
}
