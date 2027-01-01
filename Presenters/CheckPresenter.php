<?php

require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'Domain/Values/ReservationStartTimeConstraint.php');

/**
 * Puts every resource that is not hidden, and every schedule, on one
 * read-only page. Every user sees the same page, whatever their permissions.
 */
class CheckPresenter
{
    private const MINUTES_PER_HOUR = 60;

    private const MINUTES_PER_DAY = 1440;

    private const SECONDS_PER_MINUTE = 60;

    private const CHECKBOX_CHECKED = '1';

    public const RESERVED = 'reserved';

    public const PENDING = 'pending';

    public const BLACKOUT = 'blackout';

    /**
     * How many days the next reservable slot of a resource is looked for,
     * from the first day its minimum notice allows.
     */
    private const NEXT_SLOT_DAYS = 30;

    public function __construct(
        private readonly ICheckPage $page,
        private readonly IResourceRepository $resourceRepository,
        private readonly IScheduleRepository $scheduleRepository,
        private readonly IGroupViewRepository $groupRepository,
        private readonly IAttributeService $attributeService,
        private readonly IReservationViewRepository $reservationRepository
    ) {
    }

    public function PageLoad(): void
    {
        $resources = $this->GetResources();
        $resourceTypes = $this->GetResourceTypes();
        $schedules = $this->GetSchedules();
        $attributes = $this->GetVisibleAttributes();

        $layouts = [];
        foreach ($schedules as $id => $schedule) {
            $layouts[$id] = $this->scheduleRepository->GetLayout(
                scheduleId: $id,
                layoutFactory: new ScheduleLayoutFactory($schedule->GetTimezone())
            );
        }

        $this->page->BindResources($resources);
        $this->page->BindSchedules($schedules);
        $this->page->BindLayouts($layouts);
        $this->page->BindTimelines($this->GetTimelines(schedules: $schedules, layouts: $layouts));
        $this->page->BindOccupancy($this->GetOccupancy(
            resources: $resources,
            schedules: $schedules,
            layouts: $layouts
        ));
        $this->page->BindTree($this->GetTree(schedules: $schedules, resources: $resources));
        $this->page->BindResourceTypes($resourceTypes);
        $this->page->BindResourceGroups($this->GetResourceGroups(resources: $resources));
        $this->page->BindAdminGroups($this->GetAdminGroups());
        $this->page->BindStatusReasons($this->GetStatusReasons());
        $this->page->BindAttributeFilters($attributes);
        $this->page->BindResourceAttributes($this->GetResourceAttributes(resources: $resources, attributes: $attributes));
        $this->page->BindSearchTexts($this->GetSearchTexts(resources: $resources));
    }

    /**
     * Every resource that is not hidden, ordered by name.
     *
     * @return array<int, BookableResource> by resource id
     */
    private function GetResources(): array
    {
        $resources = [];
        // GetResourceList() loads neither the attributes nor the groups of
        // the resources, which the page shows: each resource is loaded whole,
        // as the resources page does
        foreach ($this->resourceRepository->GetResourceIdList() as $resourceId) {
            $resource = $this->resourceRepository->LoadById($resourceId);
            if ($resource->GetId() !== null && !$resource->IsHidden()) {
                $resources[(int) $resource->GetId()] = $resource;
            }
        }

        uasort(
            array: $resources,
            callback: static fn (BookableResource $a, BookableResource $b): int => strnatcasecmp(string1: $a->GetName(), string2: $b->GetName())
        );

        return $resources;
    }

    /**
     * Every schedule, the default schedule first and the others by name.
     *
     * @return array<int, Schedule> by schedule id
     */
    private function GetSchedules(): array
    {
        $schedules = [];
        foreach ($this->scheduleRepository->GetAll() as $schedule) {
            $schedules[(int) $schedule->GetId()] = $schedule;
        }

        uasort(
            array: $schedules,
            callback: static fn (Schedule $a, Schedule $b): int => [(int) !$a->GetIsDefault(), $a->GetName()]
                <=> [(int) !$b->GetIsDefault(), $b->GetName()]
        );

        return $schedules;
    }

    /**
     * Each schedule with its resources, in the order of the schedules and
     * with the resources ordered as they are given.
     *
     * @param array<int, Schedule> $schedules
     * @param array<int, BookableResource> $resources
     * @return array<int, array{schedule: Schedule, resources: list<BookableResource>}> by schedule id
     */
    private function GetTree(array $schedules, array $resources): array
    {
        $bySchedule = [];
        foreach ($resources as $resource) {
            $bySchedule[(int) $resource->GetScheduleId()][] = $resource;
        }

        $tree = [];
        foreach ($schedules as $id => $schedule) {
            $tree[$id] = ['schedule' => $schedule, 'resources' => $bySchedule[$id] ?? []];
        }

        return $tree;
    }

    /**
     * The days each schedule shows, with their periods. A schedule with one
     * layout for every day has one row. A schedule with daily or custom
     * layouts has a row for each day its schedule page shows, from the day
     * it starts on and for as many days as it shows, a week at most for daily
     * layouts. Times that no period covers are blocked.
     *
     * @param array<int, Schedule> $schedules
     * @param array<int, IScheduleLayout> $layouts
     * @return array<int, list<array{day: int|null, today: bool, segments: list<array{start: string, end: string, label: string, reservable: bool}>}>>
     */
    private function GetTimelines(array $schedules, array $layouts): array
    {
        $timelines = [];
        foreach ($layouts as $scheduleId => $layout) {
            $schedule = $schedules[$scheduleId];
            $timezone = $schedule->GetTimezone();

            if (!$layout->UsesCustomLayout() && !$layout->UsesDailyLayouts()) {
                $timelines[$scheduleId] = [['day' => null, 'today' => false, 'segments' => $this->Segments(parts: $this->LayoutParts(periods: $layout->GetSlots()))]];
                continue;
            }

            $today = Date::Now()->ToTimezone($timezone)->GetDate();
            $first = $this->FirstShownDate(schedule: $schedule, today: $today);
            $daysShown = max(1, (int) $schedule->GetDaysVisible());
            $customPeriods = [];
            if ($layout->UsesCustomLayout()) {
                $customPeriods = $this->scheduleRepository->GetCustomLayoutPeriodsInRange(
                    start: $first,
                    end: $first->AddDays($daysShown),
                    scheduleId: $scheduleId
                );
            } else {
                $daysShown = min($daysShown, DayOfWeek::NumberOfDays);
            }

            $timelines[$scheduleId] = [];
            for ($i = 0; $i < $daysShown; $i++) {
                $date = $first->AddDays($i);
                $timelines[$scheduleId][] = [
                    'day' => (int) $date->Weekday(),
                    'today' => $date->DateEquals($today),
                    'segments' => $this->Segments(parts: $this->DayParts(
                        layout: $layout,
                        date: $date,
                        timezone: $timezone,
                        customPeriods: $customPeriods
                    )),
                ];
            }
        }

        return $timelines;
    }

    /**
     * The first date the schedule page shows today: today, or the last day
     * the schedule starts on.
     */
    private function FirstShownDate(Schedule $schedule, Date $today): Date
    {
        $weekdayStart = (int) $schedule->GetWeekdayStart();
        if ($weekdayStart === Schedule::Today) {
            return $today;
        }

        $daysBack = ((int) $today->Weekday() - $weekdayStart + DayOfWeek::NumberOfDays) % DayOfWeek::NumberOfDays;

        return $today->AddDays(-$daysBack);
    }

    /**
     * The parts of a day with their times written out.
     *
     * @param list<array{start: int, end: int, label: string, reservable: bool}> $parts
     * @return list<array{start: string, end: string, label: string, reservable: bool}>
     */
    private function Segments(array $parts): array
    {
        return array_map(
            callback: fn (array $part): array => [
                'start' => $this->TimeOfMinute(minute: $part['start']),
                'end' => $this->TimeOfMinute(minute: $part['end']),
                'label' => $part['label'],
                'reservable' => $part['reservable'],
            ],
            array: $parts
        );
    }

    /**
     * The reservations and blackouts of today of each resource, in the
     * timezone of its schedule, and the next slot it can be booked in, today
     * or later. Only times are given, never who made a reservation or why,
     * because every user sees this page.
     *
     * @param array<int, BookableResource> $resources
     * @param array<int, Schedule> $schedules
     * @param array<int, IScheduleLayout> $layouts
     * @return array<int, array{busy: list<array{start: string, end: string, kind: string}>, next: array{date: Date, today: bool, tomorrow: bool, start: string, end: string, label: string, utc: string}|null, nextUntil: Date|null}>
     */
    private function GetOccupancy(array $resources, array $schedules, array $layouts): array
    {
        $days = [];
        foreach ($schedules as $scheduleId => $schedule) {
            $now = Date::Now()->ToTimezone($schedule->GetTimezone());
            $days[$scheduleId] = ['today' => $now->GetDate(), 'tomorrow' => $now->GetDate()->AddDays(1)];
        }

        $resourceIds = [];
        foreach ($resources as $resourceId => $resource) {
            if (isset($days[(int) $resource->GetScheduleId()])) {
                $resourceIds[] = $resourceId;
            }
        }
        if (empty($resourceIds)) {
            return [];
        }

        $searches = [];
        $begin = null;
        $end = null;
        $buffer = new TimeInterval(0);
        foreach ($resourceIds as $resourceId) {
            $resource = $resources[$resourceId];
            $scheduleId = (int) $resource->GetScheduleId();
            $day = $days[$scheduleId];
            $search = $this->SearchDays(resource: $resource, schedule: $schedules[$scheduleId], today: $day['today']);
            $searches[$resourceId] = $search;
            $last = $search === null ? $day['tomorrow'] : $this->Later(a: $day['tomorrow'], b: $search['last']->AddDays(1));
            $begin = $begin === null || $day['today']->LessThan($begin) ? $day['today']->ToUtc() : $begin;
            $end = $end === null || $last->GreaterThan($end) ? $last->ToUtc() : $end;
            if ($resource->HasBufferTime() && $resource->GetBufferTime()->TotalSeconds() > $buffer->TotalSeconds()) {
                $buffer = $resource->GetBufferTime();
            }
        }
        // a reservation just before or after the days looked at may have its buffer in them
        $range = new DateRange(begin: $begin->SubtractInterval($buffer), end: $end->AddInterval($buffer));

        $busy = [];
        $reservations = $this->reservationRepository->GetReservations(
            startDate: $range->GetBegin(),
            endDate: $range->GetEnd(),
            userIds: ReservationViewRepository::ALL_USERS,
            userLevel: ReservationUserLevel::OWNER,
            scheduleIds: ReservationViewRepository::ALL_SCHEDULES,
            resourceIds: $resourceIds
        );
        $buffered = [];
        foreach ($reservations as $reservation) {
            $kind = $reservation->RequiresApproval ? self::PENDING : self::RESERVED;
            $busy[(int) $reservation->ResourceId][] = [$reservation->StartDate, $reservation->EndDate, $kind];
            if ($reservation->HasBufferTime()) {
                $times = $reservation->BufferedTimes();
                $buffered[(int) $reservation->ResourceId][] = [$times->GetBegin(), $times->GetEnd()];
            }
        }
        $blackouts = $this->reservationRepository->GetBlackoutsWithin(
            dateRange: $range,
            scheduleId: ReservationViewRepository::ALL_SCHEDULES,
            resourceIds: $resourceIds
        );
        foreach ($blackouts as $blackout) {
            $busy[(int) $blackout->ResourceId][] = [$blackout->StartDate, $blackout->EndDate, self::BLACKOUT];
        }

        $customPeriods = $this->CustomPeriodsToSearch(resources: $resources, layouts: $layouts, searches: $searches);

        $occupancy = [];
        foreach ($resourceIds as $resourceId) {
            $resource = $resources[$resourceId];
            $scheduleId = (int) $resource->GetScheduleId();
            $day = $days[$scheduleId];
            $timezone = $schedules[$scheduleId]->GetTimezone();

            $minuteOf = fn (Date $date): int => $this->MinuteOfToday(date: $date, timezone: $timezone, today: $day['today'], tomorrow: $day['tomorrow']);
            $search = $searches[$resourceId];

            $occupancy[$resourceId] = [
                'busy' => $this->BusyTimes(busy: $this->DayIntervals(busy: $busy[$resourceId] ?? [], minuteOf: $minuteOf)),
                'next' => $search === null ? null : $this->NextBookableSlot(
                    resource: $resource,
                    schedule: $schedules[$scheduleId],
                    layout: $layouts[$scheduleId],
                    search: $search,
                    customPeriods: $customPeriods[$scheduleId] ?? [],
                    busy: $busy[$resourceId] ?? [],
                    buffered: $buffered[$resourceId] ?? [],
                    today: $day['today']
                ),
                'nextUntil' => $search['last'] ?? null,
            ];
        }

        return $occupancy;
    }

    /**
     * The days the next reservable slot of a resource is looked for, in the
     * timezone of its schedule: from the first day its minimum notice and
     * the availability of the schedule allow, for NEXT_SLOT_DAYS days at
     * most, and never past its maximum notice or the end of the
     * availability. Null when no day can be booked, or the resource cannot
     * be booked at all.
     *
     * @return array{first: Date, last: Date}|null
     */
    private function SearchDays(BookableResource $resource, Schedule $schedule, Date $today): ?array
    {
        if (!$resource->IsAvailable()) {
            return null;
        }

        $timezone = $schedule->GetTimezone();
        $dateOf = static fn (Date $date): Date => $date->ToTimezone($timezone)->GetDate();

        $first = $today;
        if ($resource->HasMinNoticeAdd()) {
            $first = $this->Later(a: $first, b: $dateOf(Date::Now()->ApplyDifference($resource->GetMinNoticeAdd()->Interval())));
        }
        if ($schedule->HasAvailability()) {
            $first = $this->Later(a: $first, b: $dateOf($schedule->GetAvailabilityBegin()));
        }

        $last = $first->AddDays(self::NEXT_SLOT_DAYS - 1);
        if ($resource->HasMaxNotice()) {
            $last = $this->Earlier(a: $last, b: $dateOf(Date::Now()->ApplyDifference($resource->GetMaxNotice()->Interval())));
        }
        if ($schedule->HasAvailability()) {
            $last = $this->Earlier(a: $last, b: $dateOf($schedule->GetAvailabilityEnd()));
        }

        return $last->LessThan($first) ? null : ['first' => $first, 'last' => $last];
    }

    /**
     * The periods of each schedule with a custom layout over the days its
     * resources are looked at, in one query a schedule.
     *
     * @param array<int, BookableResource> $resources
     * @param array<int, IScheduleLayout> $layouts
     * @param array<int, array{first: Date, last: Date}|null> $searches by resource id
     * @return array<int, SchedulePeriod[]> by schedule id
     */
    private function CustomPeriodsToSearch(array $resources, array $layouts, array $searches): array
    {
        $ranges = [];
        foreach ($searches as $resourceId => $search) {
            $scheduleId = (int) $resources[$resourceId]->GetScheduleId();
            if ($search === null || !$layouts[$scheduleId]->UsesCustomLayout()) {
                continue;
            }
            $ranges[$scheduleId] = [
                'first' => isset($ranges[$scheduleId]) ? $this->Earlier(a: $ranges[$scheduleId]['first'], b: $search['first']) : $search['first'],
                'last' => isset($ranges[$scheduleId]) ? $this->Later(a: $ranges[$scheduleId]['last'], b: $search['last']) : $search['last'],
            ];
        }

        $periods = [];
        foreach ($ranges as $scheduleId => $range) {
            $periods[$scheduleId] = $this->scheduleRepository->GetCustomLayoutPeriodsInRange(
                start: $range['first'],
                end: $range['last']->AddDays(1),
                scheduleId: $scheduleId
            );
        }

        return $periods;
    }

    /**
     * The first reservable period, from the first day searched on, that a
     * user who is not an administrator could book now: not past, out of the
     * buffers of the reservations, with the notice the resource needs,
     * within its maximum notice and the availability of the schedule, as
     * long as its minimum and maximum lengths allow, and that no reservation
     * or blackout is over.
     *
     * @param array{first: Date, last: Date} $search
     * @param SchedulePeriod[] $customPeriods
     * @param list<array{0: Date, 1: Date, 2: string}> $busy
     * @param list<array{0: Date, 1: Date}> $buffered
     * @return array{date: Date, today: bool, tomorrow: bool, start: string, end: string, label: string, utc: string}|null
     */
    private function NextBookableSlot(
        BookableResource $resource,
        Schedule $schedule,
        IScheduleLayout $layout,
        array $search,
        array $customPeriods,
        array $busy,
        array $buffered,
        Date $today
    ): ?array {
        $timezone = $schedule->GetTimezone();
        $now = Date::Now();
        $pastConstraint = $this->PastConstraint();
        $earliest = $resource->HasMinNoticeAdd() ? $now->ApplyDifference($resource->GetMinNoticeAdd()->Interval()) : null;
        $latest = $resource->HasMaxNotice() ? $now->ApplyDifference($resource->GetMaxNotice()->Interval()) : null;
        $minLength = $resource->HasMinLength() ? intdiv(num1: (int) $resource->GetMinLength()->TotalSeconds(), num2: self::SECONDS_PER_MINUTE) : 0;
        $maxLength = $resource->HasMaxLength() ? intdiv(num1: (int) $resource->GetMaxLength()->TotalSeconds(), num2: self::SECONDS_PER_MINUTE) : null;

        for ($date = $search['first']; !$date->GreaterThan($search['last']); $date = $date->AddDays(1)) {
            $nextDate = $date->AddDays(1);
            $minuteOf = fn (Date $moment): int => $this->MinuteOfToday(date: $moment, timezone: $timezone, today: $date, tomorrow: $nextDate);

            $parts = $this->DayParts(layout: $layout, date: $date, timezone: $timezone, customPeriods: $customPeriods);
            if ($schedule->HasAvailability()) {
                $from = $minuteOf($schedule->GetAvailabilityBegin());
                $until = $minuteOf($schedule->GetAvailabilityEnd());
                $parts = array_map(
                    callback: static fn (array $part): array => $part['start'] < $from || $part['end'] > $until
                        ? [...$part, 'reservable' => false]
                        : $part,
                    array: $parts
                );
            }

            $window = [
                'pastConstraint' => $pastConstraint,
                'now' => $minuteOf($now),
                'minStart' => $earliest === null ? 0 : $minuteOf($earliest),
                'maxEnd' => $latest === null ? self::MINUTES_PER_DAY : $minuteOf($latest),
                'buffers' => $this->DayIntervals(busy: $buffered, minuteOf: $minuteOf),
            ];
            $part = $this->NextBookablePart(
                parts: $parts,
                busy: $this->DayIntervals(busy: $busy, minuteOf: $minuteOf),
                window: $window,
                minLength: $minLength,
                maxLength: $maxLength
            );
            if ($part !== null) {
                $start = $this->TimeOfMinute(minute: $part['start']);

                return [
                    'date' => $date,
                    'today' => $date->DateEquals($today),
                    'tomorrow' => $date->DateEquals($today->AddDays(1)),
                    'start' => $start,
                    'end' => $this->TimeOfMinute(minute: $part['end']),
                    'label' => $part['label'],
                    'utc' => Date::Parse(dateString: $date->Format('Y-m-d') . ' ' . $start, timezone: $timezone)->ToUtc()->Format('Y-m-d H:i'),
                ];
            }
        }

        return null;
    }

    /**
     * The periods of a schedule on one date.
     *
     * @param SchedulePeriod[] $customPeriods the periods of a custom layout around the date
     * @return list<array{start: int, end: int, label: string, reservable: bool}>
     */
    private function DayParts(IScheduleLayout $layout, Date $date, string $timezone, array $customPeriods): array
    {
        if ($layout->UsesCustomLayout()) {
            return $this->CustomParts(periods: $customPeriods, date: $date, timezone: $timezone);
        }
        if ($layout->UsesDailyLayouts()) {
            return $this->LayoutParts(periods: $layout->GetSlots((int) $date->Weekday()));
        }

        return $this->LayoutParts(periods: $layout->GetSlots());
    }

    /**
     * The busy times, or the buffers, that are within one day, in minutes of
     * that day.
     *
     * @param list<array{0: Date, 1: Date, 2?: string}> $busy
     * @param callable(Date): int $minuteOf
     * @return list<array{start: int, end: int, kind: string}> a buffer has an empty kind
     */
    private function DayIntervals(array $busy, callable $minuteOf): array
    {
        $intervals = [];
        foreach ($busy as $times) {
            $from = $minuteOf($times[0]);
            $to = $minuteOf($times[1]);
            if ($to > $from) {
                $intervals[] = ['start' => $from, 'end' => $to, 'kind' => $times[2] ?? ''];
            }
        }

        return $intervals;
    }

    private function Later(Date $a, Date $b): Date
    {
        return $b->GreaterThan($a) ? $b : $a;
    }

    private function Earlier(Date $a, Date $b): Date
    {
        return $b->LessThan($a) ? $b : $a;
    }

    /**
     * When a period that has begun or ended is past, as the reservation rules
     * check it for a user who is not an administrator.
     */
    private function PastConstraint(): string
    {
        $constraint = strtolower((string) Configuration::Instance()->GetKey(ConfigKeys::RESERVATION_START_TIME_CONSTRAINT));

        return in_array(needle: $constraint, haystack: [ReservationStartTimeConstraint::CURRENT, ReservationStartTimeConstraint::NONE], strict: true)
            ? $constraint
            : ReservationStartTimeConstraint::FUTURE;
    }

    /**
     * Whether a reservation made now may use a period of one day, in minutes
     * of that day: it is not past, it is not in the buffer of a reservation,
     * and it is within the minimum and the maximum notice. A period the
     * buffer touches cannot be booked at all, as reservations start and end
     * with the periods.
     *
     * @param array{start: int, end: int, label: string, reservable: bool} $part
     * @param array{pastConstraint: string, now: int, minStart: int, maxEnd: int, buffers: list<array{start: int, end: int, kind: string}>} $window
     */
    private function IsBookableNow(array $part, array $window): bool
    {
        $isPast = match ($window['pastConstraint']) {
            ReservationStartTimeConstraint::NONE => false,
            ReservationStartTimeConstraint::CURRENT => $part['end'] < $window['now'],
            default => $part['start'] < $window['now'],
        };
        if ($isPast || $part['start'] < $window['minStart'] || $part['end'] > $window['maxEnd']) {
            return false;
        }

        foreach ($window['buffers'] as $buffer) {
            if ($buffer['start'] < $part['end'] && $buffer['end'] > $part['start']) {
                return false;
            }
        }

        return true;
    }

    /**
     * The first reservation of the day that could be made now: from the
     * first reservable period that can be booked, the periods that follow
     * it without a gap until the reservation is as long as the minimum
     * length of the resource, and never longer than its maximum length.
     * Every period must be free of reservations and blackouts and bookable
     * now. A reservation does not go on past the end of the day.
     *
     * @param list<array{start: int, end: int, label: string, reservable: bool}> $parts
     * @param list<array{start: int, end: int, kind: string}> $busy
     * @param array{pastConstraint: string, now: int, minStart: int, maxEnd: int, buffers: list<array{start: int, end: int, kind: string}>} $window
     * @param int $minLength the fewest minutes a reservation lasts, 0 for no minimum
     * @param int|null $maxLength the most minutes a reservation lasts, null for no maximum
     * @return array{start: int, end: int, label: string}|null
     */
    private function NextBookablePart(array $parts, array $busy, array $window, int $minLength = 0, ?int $maxLength = null): ?array
    {
        $bookable = function (array $part) use ($busy, $window): bool {
            if (!$part['reservable'] || !$this->IsBookableNow(part: $part, window: $window)) {
                return false;
            }
            foreach ($busy as $interval) {
                if ($interval['start'] < $part['end'] && $interval['end'] > $part['start']) {
                    return false;
                }
            }

            return true;
        };

        foreach ($parts as $first => $part) {
            if (!$bookable($part)) {
                continue;
            }
            $end = $part['end'];
            for ($next = $first + 1; $end - $part['start'] < $minLength && isset($parts[$next]); $next++) {
                if ($parts[$next]['start'] !== $end || !$bookable($parts[$next])) {
                    break;
                }
                $end = $parts[$next]['end'];
            }
            $length = $end - $part['start'];
            if ($length >= $minLength && ($maxLength === null || $length <= $maxLength)) {
                return ['start' => $part['start'], 'end' => $end, 'label' => $part['label']];
            }
        }

        return null;
    }

    /**
     * @param list<array{start: int, end: int, kind: string}> $busy
     * @return list<array{start: string, end: string, kind: string}>
     */
    private function BusyTimes(array $busy): array
    {
        usort(array: $busy, callback: static fn (array $a, array $b): int => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);

        return array_map(
            callback: fn (array $interval): array => [
                'start' => $this->TimeOfMinute(minute: $interval['start']),
                'end' => $this->TimeOfMinute(minute: $interval['end']),
                'kind' => $interval['kind'],
            ],
            array: $busy
        );
    }

    /**
     * @param LayoutPeriod[] $periods
     * @return list<array{start: int, end: int, label: string, reservable: bool}>
     */
    private function LayoutParts(array $periods): array
    {
        $parts = [];
        foreach ($periods as $period) {
            $parts[] = [
                'start' => $this->MinuteOfDay(time: $period->Start),
                'end' => $this->MinuteOfDay(time: $period->End),
                'label' => $period->IsLabelled() ? (string) $period->Label : '',
                'reservable' => $period->IsReservable(),
            ];
        }

        return $this->Parts(parts: $parts);
    }

    /**
     * The periods of a custom layout on one date.
     *
     * @param SchedulePeriod[] $periods
     * @return list<array{start: int, end: int, label: string, reservable: bool}>
     */
    private function CustomParts(array $periods, Date $date, string $timezone): array
    {
        $date = $date->GetDate();
        $nextDate = $date->AddDays(1);

        $parts = [];
        foreach ($periods as $period) {
            $start = $this->MinuteOfToday(date: $period->BeginDate(), timezone: $timezone, today: $date, tomorrow: $nextDate);
            $end = $this->MinuteOfToday(date: $period->EndDate(), timezone: $timezone, today: $date, tomorrow: $nextDate);
            if ($end > $start) {
                $parts[] = [
                    'start' => $start,
                    'end' => $end,
                    'label' => $period->IsLabelled() ? (string) $period->Label() : '',
                    'reservable' => $period->IsReservable(),
                ];
            }
        }

        return $this->Parts(parts: $parts);
    }

    /**
     * Orders the parts of a day, ends a part that ends at midnight at the end
     * of the day and fills the times between them with blocked parts.
     *
     * @param list<array{start: int, end: int, label: string, reservable: bool}> $parts minutes of the day
     * @return list<array{start: int, end: int, label: string, reservable: bool}>
     */
    private function Parts(array $parts): array
    {
        usort(array: $parts, callback: static fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        $filled = [];
        $previous = 0;
        foreach ($parts as $part) {
            $part['end'] = $part['end'] <= $part['start'] ? self::MINUTES_PER_DAY : $part['end'];
            if ($part['start'] > $previous) {
                $filled[] = ['start' => $previous, 'end' => $part['start'], 'label' => '', 'reservable' => false];
            }
            $filled[] = $part;
            $previous = max($previous, $part['end']);
        }
        if ($previous < self::MINUTES_PER_DAY) {
            $filled[] = ['start' => $previous, 'end' => self::MINUTES_PER_DAY, 'label' => '', 'reservable' => false];
        }

        return $filled;
    }

    /**
     * The minute of today of a date, 0 before today and the end of the day
     * from tomorrow on.
     */
    private function MinuteOfToday(Date $date, string $timezone, Date $today, Date $tomorrow): int
    {
        $local = $date->ToTimezone($timezone);
        if ($local->LessThan($today)) {
            return 0;
        }
        if ($local->GreaterThanOrEqual($tomorrow)) {
            return self::MINUTES_PER_DAY;
        }

        return $this->MinuteOfDay(time: $local->GetTime());
    }

    private function MinuteOfDay(Time $time): int
    {
        return (int) $time->Hour() * self::MINUTES_PER_HOUR + (int) $time->Minute();
    }

    private function TimeOfMinute(int $minute): string
    {
        return sprintf(
            '%02d:%02d',
            intdiv(num1: $minute, num2: self::MINUTES_PER_HOUR),
            $minute % self::MINUTES_PER_HOUR
        );
    }

    /**
     * The name, the location and the description of each resource as plain
     * text, for the search box: the description without its markup and its
     * entities, and every run of spaces, the non-breaking ones too, one
     * space. The page escapes it as any other text.
     *
     * @param array<int, BookableResource> $resources
     * @return array<int, string> by resource id
     */
    private function GetSearchTexts(array $resources): array
    {
        $texts = [];
        foreach ($resources as $resourceId => $resource) {
            // a tag between two words keeps them apart, as the page shows them
            $description = (string) preg_replace(
                pattern: '/<[^>]*>/',
                replacement: ' ',
                subject: RichTextHtmlSanitizer::Sanitize((string) $resource->GetDescription())
            );
            $text = implode(separator: ' ', array: [
                (string) $resource->GetName(),
                (string) $resource->GetLocation(),
                html_entity_decode(string: $description, flags: ENT_QUOTES | ENT_HTML5, encoding: 'UTF-8'),
            ]);
            $texts[$resourceId] = trim((string) preg_replace(pattern: '/[\s\x{00A0}]+/u', replacement: ' ', subject: $text));
        }

        return $texts;
    }

    /**
     * @return array<int, ResourceType> by resource type id
     */
    private function GetResourceTypes(): array
    {
        $types = [];
        foreach ($this->resourceRepository->GetResourceTypes() as $type) {
            $types[(int) $type->Id()] = $type;
        }

        return $types;
    }

    /**
     * The resource groups that hold at least one of the resources, by name.
     *
     * @param array<int, BookableResource> $resources
     * @return array<int, ResourceGroup> by resource group id
     */
    private function GetResourceGroups(array $resources): array
    {
        $usedIds = [];
        foreach ($resources as $resource) {
            foreach ($resource->GetResourceGroupIds() as $groupId) {
                $usedIds[(int) $groupId] = true;
            }
        }

        $groups = [];
        foreach ($this->resourceRepository->GetResourceGroupsList() as $group) {
            if (isset($usedIds[(int) $group->id])) {
                $groups[(int) $group->id] = $group;
            }
        }

        uasort(
            array: $groups,
            callback: static fn (ResourceGroup $a, ResourceGroup $b): int => strnatcasecmp(string1: $a->name, string2: $b->name)
        );

        return $groups;
    }

    /**
     * The groups that may administer resources or schedules.
     *
     * @return array<int, GroupItemView> by group id
     */
    private function GetAdminGroups(): array
    {
        $groups = [];
        foreach ([RoleLevel::RESOURCE_ADMIN, RoleLevel::SCHEDULE_ADMIN] as $roleLevel) {
            foreach ($this->groupRepository->GetGroupsByRole($roleLevel) as $group) {
                $groups[(int) $group->Id] = $group;
            }
        }

        return $groups;
    }

    /**
     * @return array<int, ResourceStatusReason> by reason id
     */
    private function GetStatusReasons(): array
    {
        $reasons = [];
        foreach ($this->resourceRepository->GetStatusReasons() as $reason) {
            $reasons[(int) $reason->Id()] = $reason;
        }

        return $reasons;
    }

    /**
     * The resource attributes in their sort order, without the ones reserved
     * to administrators: the page is the same for every user.
     *
     * @return list<CustomAttribute>
     */
    private function GetVisibleAttributes(): array
    {
        $attributes = [];
        foreach ($this->attributeService->GetByCategory(CustomAttributeCategory::RESOURCE) as $attribute) {
            if (!$attribute->AdminOnly()) {
                $attributes[] = $attribute;
            }
        }

        return $attributes;
    }

    /**
     * The attributes that apply to each resource, with the value to show
     * and the raw value to filter on.
     *
     * @param array<int, BookableResource> $resources
     * @param list<CustomAttribute> $attributes
     * @return array<int, list<array{attribute: CustomAttribute, value: string, display: string|null}>> by resource id
     */
    private function GetResourceAttributes(array $resources, array $attributes): array
    {
        $values = [];
        foreach ($resources as $resourceId => $resource) {
            $values[$resourceId] = [];
            foreach ($attributes as $attribute) {
                if (!$attribute->AppliesToEntity($resourceId)) {
                    continue;
                }
                $value = trim((string) $resource->GetAttributeValue($attribute->Id()));
                $values[$resourceId][] = [
                    'attribute' => $attribute,
                    'value' => $value,
                    'display' => $this->DisplayValue(attribute: $attribute, value: $value),
                ];
            }
        }

        return $values;
    }

    /**
     * The value of an attribute as the page shows it: null when it has no
     * value, and the translation of Yes for a checked checkbox.
     */
    private function DisplayValue(CustomAttribute $attribute, string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        if ((int) $attribute->Type() === CustomAttributeTypes::CHECKBOX) {
            return $value === self::CHECKBOX_CHECKED ? Resources::GetInstance()->GetString('Yes') : null;
        }

        return $value;
    }
}
