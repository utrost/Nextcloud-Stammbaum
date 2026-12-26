<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Controller;

use OCA\Stammbaum\Service\Problem;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\{JSONResponse, Response};
use OCP\{IRequest, IUserSession};
use Psr\Log\LoggerInterface;

abstract class SessionApiController extends Controller
{
    protected const FAILURE = [
        'error' => 'server_error',
        'message' => 'The operation could not be completed. Retry after checking the current information.',
    ];
    protected const INCLUDE_DETAILS = true;
    protected const BROWSER_ONLY = false;

    public function __construct(
        string $appName,
        IRequest $request,
        private IUserSession $session,
        private LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request);
    }

    final protected function respond(callable $action, int $status = 200): Response
    {
        try {
            $user = $this->session->getUser();
            if (
                !$user ||
                !$user->isEnabled() ||
                (static::BROWSER_ONLY &&
                    ($this->request->getHeader('Authorization') !== '' ||
                        $this->request->getHeader('PHP_AUTH_USER') !== ''))
            ) {
                throw new Problem('unauthenticated', 'Sign in to continue.', 401);
            }
            $value = $action($user->getUID());
            $response = $value instanceof Response ? $value : new JSONResponse($value, $status);
        } catch (Problem $problem) {
            $body = ['error' => $problem->errorCode, 'message' => $problem->getMessage()];
            if (static::INCLUDE_DETAILS) {
                $body['details'] = $problem->details;
            }
            $response = new JSONResponse($body, $problem->status);
            $retryAfter = $problem->details['retryAfter'] ?? null;
            if ($problem->status === 429 && is_int($retryAfter) && $retryAfter > 0) {
                $response->addHeader('Retry-After', (string) $retryAfter);
            }
        } catch (\Throwable $error) {
            $this->logger->error('Stammbaum API operation failed', [
                'app' => 'stammbaum',
                'controller' => static::class,
                'exceptionType' => $error::class,
            ]);
            $response = new JSONResponse(static::FAILURE, 500);
        }
        $response->addHeader('Cache-Control', 'private, no-store');
        $response->addHeader('X-Content-Type-Options', 'nosniff');
        return $response;
    }
}
