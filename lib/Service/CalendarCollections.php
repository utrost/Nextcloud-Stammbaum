<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Service;

use OCP\App\IAppManager;
use OCP\Calendar\{ICalendar, ICalendarIsShared, ICreateFromString, IManager};
use OCP\{Constants, IUserManager};

final class CalendarCollections
{
    public function __construct(
        private Trees $trees,
        private IManager $calendars,
        private IAppManager $apps,
        private IUserManager $users,
    ) {}

    private function available(string $actor, bool $appointment): bool
    {
        $user = $this->users->get($actor);
        return $user && $this->apps->isEnabledForUser($appointment ? 'calendar' : 'tasks', $user);
    }

    private static function validUri(string $uri, bool $appointment): bool
    {
        return preg_match('/\A[a-zA-Z0-9_.-]{1,160}\z/D', $uri) === 1 &&
            (!$appointment || !str_starts_with($uri, 'contact_birthdays'));
    }

    private static function eligible(ICalendar $calendar, bool $appointment): bool
    {
        return !$calendar->isDeleted() &&
            self::validUri($calendar->getUri(), $appointment) &&
            (!$appointment || $calendar instanceof ICreateFromString);
    }

    public function writable(string $actor, string $uri, bool $appointment): ICalendar
    {
        if (!self::validUri($uri, $appointment)) {
            throw Problem::missing();
        }
        if (!$this->available($actor, $appointment)) {
            throw new Problem(
                'unavailable',
                $appointment
                    ? 'Nextcloud Calendar is not available for this account.'
                    : 'Nextcloud Tasks is not available for this account.',
                409,
            );
        }
        foreach (
            $this->calendars->getCalendarsForPrincipal('principals/users/' . $actor, [$uri])
            as $calendar
        ) {
            if (
                $calendar->getUri() === $uri &&
                self::eligible($calendar, $appointment) &&
                $calendar->getPermissions() & Constants::PERMISSION_CREATE
            ) {
                return $calendar;
            }
        }
        throw Problem::missing();
    }

    public function collections(string $actor, int $page, bool $appointment): array
    {
        if ($page < 0 || $page > 10000) {
            throw new Problem(
                'validation',
                $appointment ? 'Choose an available calendar page.' : 'Choose an available task-list page.',
            );
        }
        $this->trees->active($actor);
        if (!$this->available($actor, $appointment)) {
            return ['available' => false, 'items' => [], 'readOnlyItems' => [], 'nextPage' => null];
        }
        $items = [];
        $readOnly = [];
        $choices = [];
        foreach ($this->calendars->getCalendarsForPrincipal('principals/users/' . $actor) as $c) {
            if (!self::eligible($c, $appointment)) {
                continue;
            }
            $choices[] = $c;
        }
        usort($choices, fn($a, $b) => strcmp($a->getUri(), $b->getUri()));
        foreach (array_slice($choices, $page * 50, 50) as $c) {
            $entry = [
                'uri' => $c->getUri(),
                'name' => $c->getDisplayName() ?: $c->getUri(),
                'audience' =>
                    $c instanceof ICalendarIsShared && $c->isShared() ? 'shared-with-me' : 'unknown',
                'componentCheck' => 'authenticated-dav',
            ];
            if ($c->getPermissions() & Constants::PERMISSION_CREATE) {
                $items[] = $entry;
            } else {
                $readOnly[] = $entry + ['state' => 'read-only'];
            }
        }
        return [
            'available' => true,
            'items' => $items,
            'readOnlyItems' => $readOnly,
            'nextPage' => count($choices) > ($page + 1) * 50 ? $page + 1 : null,
        ];
    }
}
