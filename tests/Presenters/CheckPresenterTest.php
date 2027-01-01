<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/CheckPage.php');

class CheckPresenterTest extends TestBase
{
    private const MAIN_SCHEDULE = 1;

    private const LAB_SCHEDULE = 2;

    private const EMPTY_SCHEDULE = 3;

    private const ROOM_TYPE = 7;

    private const FLOOR_ATTRIBUTE = 20;

    private const ADMIN_ATTRIBUTE = 21;

    private const ACCESSIBLE_ATTRIBUTE = 22;

    private const GROUP_ID = 30;

    private FakeCheckPage $page;

    private IResourceRepository&PHPUnit\Framework\MockObject\MockObject $resourceRepository;

    private IScheduleRepository&PHPUnit\Framework\MockObject\MockObject $scheduleRepository;

    private IGroupViewRepository&PHPUnit\Framework\MockObject\MockObject $groupRepository;

    private IAttributeService&PHPUnit\Framework\MockObject\MockObject $attributeService;

    /**
     * @var array<int, BookableResource>
     */
    private array $resources = [];

    private ?IScheduleLayout $layout = null;

    /**
     * @var array<int, FakeSchedule>
     */
    private array $schedules = [];

    private IReservationViewRepository&PHPUnit\Framework\MockObject\MockObject $reservationRepository;

    /**
     * @var ReservationItemView[]
     */
    private array $reservations = [];

    /**
     * @var BlackoutItemView[]
     */
    private array $blackouts = [];

    public function setUp(): void
    {
        parent::setUp();

        $this->page = new FakeCheckPage();
        $this->resourceRepository = $this->createMock(IResourceRepository::class);
        $this->scheduleRepository = $this->createMock(IScheduleRepository::class);
        $this->groupRepository = $this->createMock(IGroupViewRepository::class);
        $this->attributeService = $this->createMock(IAttributeService::class);
        $this->reservationRepository = $this->createMock(IReservationViewRepository::class);
        $this->reservationRepository->method('GetReservations')->willReturnCallback(fn () => $this->reservations);
        $this->reservationRepository->method('GetBlackoutsWithin')->willReturnCallback(fn () => $this->blackouts);

        $this->addResource(id: 1, name: 'Room 10', scheduleId: self::MAIN_SCHEDULE, typeId: self::ROOM_TYPE);
        $this->addResource(id: 2, name: 'Room 9', scheduleId: self::MAIN_SCHEDULE, typeId: null);
        $this->addResource(id: 3, name: 'Lathe', scheduleId: self::LAB_SCHEDULE, typeId: self::ROOM_TYPE);
        $hidden = $this->addResource(id: 4, name: 'Hidden', scheduleId: self::LAB_SCHEDULE, typeId: null);
        $hidden->ChangeStatus(ResourceStatus::HIDDEN);
        $this->resources[1]->WithResourceGroupId(self::GROUP_ID);
        $this->resources[1]->WithAttribute(new AttributeValue(attributeId: self::FLOOR_ATTRIBUTE, value: '3'));
        $this->resources[1]->WithAttribute(new AttributeValue(attributeId: self::ACCESSIBLE_ATTRIBUTE, value: '1'));

        $this->resourceRepository->method('LoadById')
            ->willReturnCallback(fn ($id) => $this->resources[$id] ?? BookableResource::Null());
        $this->resourceRepository->expects($this->never())->method('GetUserResourcePermissions');
        $this->resourceRepository->expects($this->never())->method('GetUserGroupResourcePermissions');
        $this->resourceRepository->method('GetResourceIdList')->willReturn([1 => 1, 2 => 2, 3 => 3, 4 => 4]);
        $this->resourceRepository->method('GetResourceTypes')
            ->willReturn([new ResourceType(id: self::ROOM_TYPE, name: 'Room', description: '')]);
        $this->resourceRepository->method('GetResourceGroupsList')->willReturn([
            new ResourceGroup(id: self::GROUP_ID, name: 'Building A'),
            new ResourceGroup(id: self::GROUP_ID + 1, name: 'Unused'),
        ]);
        $this->resourceRepository->method('GetStatusReasons')->willReturn([]);

        $this->schedules = [
            self::LAB_SCHEDULE => new FakeSchedule(id: self::LAB_SCHEDULE, name: 'Lab', isDefault: false),
            self::EMPTY_SCHEDULE => new FakeSchedule(id: self::EMPTY_SCHEDULE, name: 'Empty', isDefault: false),
            self::MAIN_SCHEDULE => new FakeSchedule(id: self::MAIN_SCHEDULE, name: 'Main', isDefault: true),
        ];
        foreach ($this->schedules as $schedule) {
            $schedule->SetAvailableAllYear();
        }
        $this->scheduleRepository->method('GetAll')->willReturnCallback(fn () => array_values($this->schedules));
        $this->scheduleRepository->method('GetLayout')
            ->willReturnCallback(fn ($scheduleId) => $scheduleId === self::MAIN_SCHEDULE && $this->layout !== null ? $this->layout : $this->createLayout());

        $this->groupRepository->method('GetGroupsByRole')->willReturn([]);

        $this->attributeService->method('GetByCategory')->willReturn([
            new CustomAttribute(
                id: self::FLOOR_ATTRIBUTE,
                label: 'Floor',
                type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
                category: CustomAttributeCategory::RESOURCE,
                regex: null,
                required: false,
                possibleValues: null,
                sortOrder: 1
            ),
            new CustomAttribute(
                id: self::ADMIN_ATTRIBUTE,
                label: 'Cost centre',
                type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
                category: CustomAttributeCategory::RESOURCE,
                regex: null,
                required: false,
                possibleValues: null,
                sortOrder: 2,
                entityIds: [],
                adminOnly: true
            ),
            new CustomAttribute(
                id: self::ACCESSIBLE_ATTRIBUTE,
                label: 'Accessible',
                type: CustomAttributeTypes::CHECKBOX,
                category: CustomAttributeCategory::RESOURCE,
                regex: null,
                required: false,
                possibleValues: null,
                sortOrder: 3,
                entityIds: [1]
            ),
        ]);
    }

    public function testBindsEveryResourceWithoutHiddenOnesByName(): void
    {
        $this->load();

        $this->assertSame([3, 2, 1], array_keys($this->page->resources));
    }

    public function testBindsEveryScheduleTheEmptyOnesTooTheDefaultOneFirst(): void
    {
        $this->load();

        $this->assertSame(
            [self::MAIN_SCHEDULE, self::EMPTY_SCHEDULE, self::LAB_SCHEDULE],
            array_keys($this->page->schedules)
        );
        $this->assertSame(array_keys($this->page->schedules), array_keys($this->page->layouts));
        $this->assertSame(array_keys($this->page->schedules), array_keys($this->page->tree));
        $this->assertSame([], $this->page->tree[self::EMPTY_SCHEDULE]['resources']);
    }

    public function testTreeListsTheResourcesOfEachScheduleByName(): void
    {
        $this->load();

        $main = $this->page->tree[self::MAIN_SCHEDULE];
        $this->assertSame(self::MAIN_SCHEDULE, $main['schedule']->GetId());
        $this->assertCount(2, $main['resources']);
        $this->assertSame(
            ['Room 9', 'Room 10'],
            array_map(callback: fn (BookableResource $resource) => $resource->GetName(), array: $main['resources'])
        );
        // the hidden resource of the lab is left out
        $this->assertSame(['Lathe'], array_map(callback: fn (BookableResource $resource) => $resource->GetName(), array: $this->page->tree[self::LAB_SCHEDULE]['resources']));
    }

    public function testTimelineHasEveryPeriodOfTheSchedule(): void
    {
        $this->load();

        $this->assertSame(
            [[
                'day' => null,
                'today' => false,
                'segments' => [
                    ['start' => '00:00', 'end' => '08:00', 'label' => '', 'reservable' => false],
                    ['start' => '08:00', 'end' => '20:00', 'label' => 'Day', 'reservable' => true],
                    ['start' => '20:00', 'end' => '24:00', 'label' => '', 'reservable' => false],
                ],
            ]],
            $this->page->timelines[self::MAIN_SCHEDULE]
        );
    }

    public function testDailyLayoutHasATimelineForEachDayTheScheduleShows(): void
    {
        // 31 December 2026 is a Thursday; the schedule starts on Sunday and shows 7 days
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 18:00', timezone: 'UTC'));
        $this->useDailyLayout();

        $this->load();

        $rows = $this->page->timelines[self::MAIN_SCHEDULE];
        $this->assertSame(DayOfWeek::Days(), array_column(array: $rows, column_key: 'day'));
        $this->assertSame([false, false, false, false, true, false, false], array_column(array: $rows, column_key: 'today'));
        $this->assertSame(
            ['00:00', '09:00', '17:00'],
            array_column(array: $rows[DayOfWeek::MONDAY]['segments'], column_key: 'start')
        );
        $this->assertSame(
            ['00:00', '09:00', '17:00', '18:00'],
            array_column(array: $rows[DayOfWeek::FRIDAY]['segments'], column_key: 'start')
        );
    }

    public function testDailyLayoutStartsOnTheDayOfTheScheduleAndShowsItsDays(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 18:00', timezone: 'UTC'));
        $this->schedules[self::MAIN_SCHEDULE]->SetWeekdayStart(DayOfWeek::MONDAY);
        $this->schedules[self::MAIN_SCHEDULE]->SetDaysVisible(6);
        $this->useDailyLayout();

        $this->load();

        $rows = $this->page->timelines[self::MAIN_SCHEDULE];
        $this->assertSame(
            [DayOfWeek::MONDAY, DayOfWeek::TUESDAY, DayOfWeek::WEDNESDAY, DayOfWeek::THURSDAY, DayOfWeek::FRIDAY, DayOfWeek::SATURDAY],
            array_column(array: $rows, column_key: 'day')
        );
    }

    public function testDailyLayoutOfAScheduleStartingTodayShowsAWeekAtMost(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 18:00', timezone: 'UTC'));
        $this->schedules[self::MAIN_SCHEDULE]->SetWeekdayStart(Schedule::Today);
        $this->schedules[self::MAIN_SCHEDULE]->SetDaysVisible(10);
        $this->useDailyLayout();

        $this->load();

        $rows = $this->page->timelines[self::MAIN_SCHEDULE];
        $this->assertCount(DayOfWeek::NumberOfDays, $rows);
        $this->assertSame(DayOfWeek::THURSDAY, $rows[0]['day']);
        $this->assertTrue($rows[0]['today']);
    }

    public function testCustomLayoutHasATimelineForEachDateTheScheduleShowsInItsTimezone(): void
    {
        // 21:00 on Thursday 31 December in America/Chicago, the timezone of the schedule
        Date::_SetNow(Date::Parse(dateString: '2027-01-01 03:00', timezone: 'UTC'));
        $this->layout = new CustomScheduleLayout(targetTimezone: 'UTC', scheduleId: self::MAIN_SCHEDULE, repository: $this->scheduleRepository);
        $ranges = [];
        $this->scheduleRepository->method('GetCustomLayoutPeriodsInRange')
            ->willReturnCallback(function (Date $start, Date $end, int $scheduleId) use (&$ranges): array {
                $ranges[] = [$start->Format('Y-m-d H:i'), $end->Format('Y-m-d H:i'), $scheduleId];

                return [
                    new SchedulePeriod(begin: Date::Parse(dateString: '2026-12-31 05:00', timezone: 'UTC'), end: Date::Parse(dateString: '2026-12-31 07:00', timezone: 'UTC')),
                    new SchedulePeriod(begin: Date::Parse(dateString: '2026-12-31 16:00', timezone: 'UTC'), end: Date::Parse(dateString: '2026-12-31 17:30', timezone: 'UTC')),
                    new SchedulePeriod(begin: Date::Parse(dateString: '2027-01-01 05:00', timezone: 'UTC'), end: Date::Parse(dateString: '2027-01-01 07:00', timezone: 'UTC')),
                ];
            });
        $this->scheduleRepository->expects($this->never())->method('GetCustomLayoutPeriods');

        $this->load();

        // the days the schedule shows, then the days the next reservable slot is looked for
        $this->assertSame(
            [
                ['2026-12-27 00:00', '2027-01-03 00:00', self::MAIN_SCHEDULE],
                ['2026-12-31 00:00', '2027-01-30 00:00', self::MAIN_SCHEDULE],
            ],
            $ranges
        );

        $rows = $this->page->timelines[self::MAIN_SCHEDULE];
        $this->assertCount(7, $rows);
        $this->assertSame([false, false, false, false, true, false, false], array_column(array: $rows, column_key: 'today'));
        $this->assertSame(
            [
                ['start' => '00:00', 'end' => '01:00', 'label' => '', 'reservable' => true],
                ['start' => '01:00', 'end' => '10:00', 'label' => '', 'reservable' => false],
                ['start' => '10:00', 'end' => '11:30', 'label' => '', 'reservable' => true],
                ['start' => '11:30', 'end' => '23:00', 'label' => '', 'reservable' => false],
                ['start' => '23:00', 'end' => '24:00', 'label' => '', 'reservable' => true],
            ],
            $rows[4]['segments']
        );
        $this->assertSame(
            [
                ['start' => '00:00', 'end' => '01:00', 'label' => '', 'reservable' => true],
                ['start' => '01:00', 'end' => '24:00', 'label' => '', 'reservable' => false],
            ],
            $rows[5]['segments']
        );
        // 23:00 on Thursday is the next period that has not begun
        $this->assertSame('2026-12-31 23:00–24:00', $this->next(resourceId: 1));
    }

    public function testCustomLayoutShowsOnlyTheDaysOfTheSchedule(): void
    {
        // Thursday; the schedule shows Monday to Wednesday
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 18:00', timezone: 'UTC'));
        $this->schedules[self::MAIN_SCHEDULE]->SetWeekdayStart(DayOfWeek::MONDAY);
        $this->schedules[self::MAIN_SCHEDULE]->SetDaysVisible(3);
        $this->layout = new CustomScheduleLayout(targetTimezone: 'UTC', scheduleId: self::MAIN_SCHEDULE, repository: $this->scheduleRepository);
        $this->scheduleRepository->method('GetCustomLayoutPeriodsInRange')->willReturn([]);
        $this->scheduleRepository->expects($this->never())->method('GetCustomLayoutPeriods');

        $this->load();

        $this->assertCount(3, $this->page->timelines[self::MAIN_SCHEDULE]);
        $this->assertNull($this->page->occupancy[1]['next']);
    }

    public function testCustomLayoutWithoutPeriodsIsBlockedAllDay(): void
    {
        $this->layout = new CustomScheduleLayout(targetTimezone: 'UTC', scheduleId: self::MAIN_SCHEDULE, repository: $this->scheduleRepository);
        $this->scheduleRepository->method('GetCustomLayoutPeriodsInRange')->willReturn([]);

        $this->load();

        $this->assertSame(
            [['start' => '00:00', 'end' => '24:00', 'label' => '', 'reservable' => false]],
            $this->page->timelines[self::MAIN_SCHEDULE][0]['segments']
        );
    }

    public function testOccupancyListsTheReservationsAndBlackoutsOfToday(): void
    {
        // noon on 31 December in America/Chicago, the timezone of the schedules
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 18:00', timezone: 'UTC'));
        $this->reservations = [
            $this->reservation(resourceId: 1, start: '2026-12-30 20:00', end: '2026-12-31 09:00'),
            $this->reservation(resourceId: 1, start: '2026-12-31 10:00', end: '2026-12-31 11:00', pending: true),
            $this->reservation(resourceId: 1, start: '2026-12-31 10:30', end: '2026-12-31 12:00'),
        ];
        $this->blackouts = [$this->blackout(resourceId: 1, start: '2026-12-31 14:00', end: '2026-12-31 15:00')];

        $this->load();

        $occupancy = $this->page->occupancy[1];
        $this->assertSame(
            [
                ['start' => '00:00', 'end' => '09:00', 'kind' => CheckPresenter::RESERVED],
                ['start' => '10:00', 'end' => '11:00', 'kind' => CheckPresenter::PENDING],
                ['start' => '10:30', 'end' => '12:00', 'kind' => CheckPresenter::RESERVED],
                ['start' => '14:00', 'end' => '15:00', 'kind' => CheckPresenter::BLACKOUT],
            ],
            $occupancy['busy']
        );
        $this->assertSame([], $this->page->occupancy[2]['busy']);
        $this->assertSame([3, 2, 1], array_keys($this->page->occupancy));
    }

    public function testNextReservableSlotGivesTheNoticeTheResourceNeeds(): void
    {
        // 10:30 in America/Chicago
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 16:30', timezone: 'UTC'));
        $this->useTwoHourPeriods();
        $this->resources[1]->SetMinNoticeAdd(TimeInterval::FromHours(2)->TotalSeconds());

        $this->load();

        $this->assertSame('2026-12-31 14:00–16:00', $this->next(resourceId: 1));
        $this->assertTrue($this->page->occupancy[1]['next']['today']);
        $this->assertSame('2026-12-31 12:00–14:00', $this->next(resourceId: 2));
    }

    public function testNextReservableSlotKeepsToTheMaximumNotice(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 16:30', timezone: 'UTC'));
        $this->useTwoHourPeriods();
        $this->resources[1]->SetMaxNotice(TimeInterval::FromHours(3)->TotalSeconds());

        $this->load();

        // nothing can be booked after 13:30 today, so no other day is looked at
        $this->assertNull($this->page->occupancy[1]['next']);
        $this->assertSame('2026-12-31', $this->page->occupancy[1]['nextUntil']->Format('Y-m-d'));
    }

    public function testNextReservableSlotIsThePeriodUnderWayWhenTheCurrentPeriodIsAllowed(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 16:30', timezone: 'UTC'));
        $this->fakeConfig->SetKey(configDef: ConfigKeys::RESERVATION_START_TIME_CONSTRAINT, value: ReservationStartTimeConstraint::CURRENT);
        $this->useTwoHourPeriods();

        $this->load();

        $this->assertSame('2026-12-31 10:00–12:00', $this->next(resourceId: 1));
    }

    public function testNextReservableSlotMayHaveBegunWhenAnyTimeIsAllowed(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 16:30', timezone: 'UTC'));
        $this->fakeConfig->SetKey(configDef: ConfigKeys::RESERVATION_START_TIME_CONSTRAINT, value: ReservationStartTimeConstraint::NONE);
        $this->useTwoHourPeriods();

        $this->load();

        $this->assertSame('2026-12-31 06:00–08:00', $this->next(resourceId: 1));
    }

    public function testNextReservablePeriodIsFreeOfReservationsAndBlackouts(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 16:30', timezone: 'UTC'));
        $this->useTwoHourPeriods();
        $this->reservations = [$this->reservation(resourceId: 1, start: '2026-12-31 12:30', end: '2026-12-31 13:00')];
        $this->blackouts = [$this->blackout(resourceId: 1, start: '2026-12-31 14:00', end: '2026-12-31 16:00')];

        $this->load();

        $this->assertSame('2026-12-31 16:00–18:00', $this->next(resourceId: 1));
    }

    public function testNextReservableSlotIsOutOfTheBufferOfAReservation(): void
    {
        // 07:00 in America/Chicago
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 13:00', timezone: 'UTC'));
        $this->useTwoHourPeriods();
        $reservation = $this->reservation(resourceId: 1, start: '2026-12-31 12:00', end: '2026-12-31 14:00');
        $reservation->WithBufferTime(TimeInterval::FromMinutes(15)->TotalSeconds());
        $this->reservations = [$reservation];

        $this->load();

        $this->assertSame('2026-12-31 08:00–10:00', $this->next(resourceId: 1));
        $this->assertSame(
            [['start' => '12:00', 'end' => '14:00', 'kind' => CheckPresenter::RESERVED]],
            $this->page->occupancy[1]['busy']
        );
    }

    public function testOccupancyAsksForTheBufferOfReservationsAroundToday(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 18:00', timezone: 'UTC'));
        $this->resources[1]->SetBufferTime(TimeInterval::FromMinutes(30)->TotalSeconds());
        $this->reservationRepository = $this->createMock(IReservationViewRepository::class);
        $this->reservationRepository->expects($this->once())->method('GetReservations')
            ->with(
                $this->callback(fn (Date $date) => $date->ToUtc()->Format('Y-m-d H:i') === '2026-12-31 05:30'),
                // the last day the next reservable slot is looked for ends on 29 January
                $this->callback(fn (Date $date) => $date->ToUtc()->Format('Y-m-d H:i') === '2027-01-30 06:30'),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything()
            )
            ->willReturn([]);
        $this->reservationRepository->method('GetBlackoutsWithin')->willReturn([]);

        $this->load();
    }

    public function testOccupancyAsksOnceForTheDaysOfEveryResource(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 18:00', timezone: 'UTC'));
        $this->reservationRepository = $this->createMock(IReservationViewRepository::class);
        $this->reservationRepository->expects($this->once())->method('GetReservations')
            ->with(
                $this->callback(fn (Date $date) => $date->ToUtc()->Format('Y-m-d H:i') === '2026-12-31 06:00'),
                $this->callback(fn (Date $date) => $date->ToUtc()->Format('Y-m-d H:i') === '2027-01-30 06:00'),
                ReservationViewRepository::ALL_USERS,
                ReservationUserLevel::OWNER,
                ReservationViewRepository::ALL_SCHEDULES,
                [3, 2, 1]
            )
            ->willReturn([]);
        $this->reservationRepository->expects($this->once())->method('GetBlackoutsWithin')->willReturn([]);

        $this->load();

        $this->assertCount(3, $this->page->occupancy);
    }

    public function testNextReservableSlotOfADailyLayoutUsesTheLayoutOfToday(): void
    {
        // 31 December 2026 is a Thursday
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 18:00', timezone: 'UTC'));
        $this->layout = new ScheduleLayout('UTC');
        foreach (DayOfWeek::Days() as $day) {
            $start = $day === DayOfWeek::THURSDAY ? new Time(hour: 6, minute: 0) : new Time(hour: 9, minute: 0);
            $this->layout->AppendPeriod(startTime: $start, endTime: new Time(hour: 18, minute: 0), label: null, dayOfWeek: $day);
        }

        $this->load();

        // the period of Thursday has begun, Friday opens at 09:00
        $this->assertSame('2027-01-01 09:00–18:00', $this->next(resourceId: 1));
    }

    public function testNextReservableSlotIsOnALaterDayWhenTodayHasNone(): void
    {
        // 20:30 on Thursday 31 December in America/Chicago
        Date::_SetNow(Date::Parse(dateString: '2027-01-01 02:30', timezone: 'UTC'));
        $this->useTwoHourPeriods();
        $this->reservations = [$this->reservation(resourceId: 1, start: '2027-01-01 06:00', end: '2027-01-01 08:00')];

        $this->load();

        $this->assertSame('2027-01-01 08:00–10:00', $this->next(resourceId: 1));
        $this->assertFalse($this->page->occupancy[1]['next']['today']);
        $this->assertTrue($this->page->occupancy[1]['next']['tomorrow']);
        // 08:00 in America/Chicago, to order the slots of schedules in other timezones
        $this->assertSame('2027-01-01 14:00', $this->page->occupancy[1]['next']['utc']);
        $this->assertSame('2027-01-01 06:00–08:00', $this->next(resourceId: 2));
    }

    public function testNextReservableSlotWaitsForTheMinimumNoticeOfTheResource(): void
    {
        // 10:30 on Thursday 31 December in America/Chicago, two days of notice
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 16:30', timezone: 'UTC'));
        $this->useTwoHourPeriods();
        $this->resources[1]->SetMinNoticeAdd(TimeInterval::FromDays(2)->TotalSeconds());

        $this->load();

        $this->assertSame('2027-01-02 12:00–14:00', $this->next(resourceId: 1));
        $this->assertFalse($this->page->occupancy[1]['next']['tomorrow']);
    }

    public function testNextReservableSlotJoinsThePeriodsTheMinimumLengthNeeds(): void
    {
        // 10:30 in America/Chicago; three hours at least, so two periods of two hours
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 16:30', timezone: 'UTC'));
        $this->useTwoHourPeriods();
        $this->resources[1]->SetMinLength(TimeInterval::FromHours(3)->TotalSeconds());
        $this->resources[2]->SetMinLength(TimeInterval::FromHours(3)->TotalSeconds());
        $this->reservations = [$this->reservation(resourceId: 2, start: '2026-12-31 14:00', end: '2026-12-31 16:00')];

        $this->load();

        $this->assertSame('2026-12-31 12:00–16:00', $this->next(resourceId: 1));
        // the period before the reservation is too short on its own
        $this->assertSame('2026-12-31 16:00–20:00', $this->next(resourceId: 2));
    }

    public function testNextReservableSlotKeepsToTheMaximumLength(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 16:30', timezone: 'UTC'));
        $this->useTwoHourPeriods();
        $this->resources[1]->SetMaxLength(TimeInterval::FromHours(1)->TotalSeconds());

        $this->load();

        // every period is longer than an hour
        $this->assertNull($this->page->occupancy[1]['next']);
        $this->assertSame('2026-12-31 12:00–14:00', $this->next(resourceId: 2));
    }

    public function testNextReservableSlotUsesTheLayoutOfItsDay(): void
    {
        // 18:30 on Thursday; Friday opens at 09:00
        Date::_SetNow(Date::Parse(dateString: '2027-01-01 00:30', timezone: 'UTC'));
        $this->useDailyLayout();

        $this->load();

        $this->assertSame('2027-01-01 09:00–17:00', $this->next(resourceId: 1));
    }

    public function testNextReservableSlotKeepsToTheAvailabilityOfTheSchedule(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 16:30', timezone: 'UTC'));
        $this->useTwoHourPeriods();
        $this->schedules[self::MAIN_SCHEDULE]->SetAvailability(
            start: Date::Parse(dateString: '2027-01-05', timezone: 'America/Chicago'),
            end: Date::Parse(dateString: '2027-02-01', timezone: 'America/Chicago')
        );

        $this->load();

        $this->assertSame('2027-01-05 06:00–08:00', $this->next(resourceId: 1));
    }

    public function testNextReservableSlotIsLookedForAMonthAtMost(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 16:30', timezone: 'UTC'));
        $this->useTwoHourPeriods();
        $this->blackouts = [$this->blackout(resourceId: 1, start: '2026-12-31 00:00', end: '2027-03-01 00:00')];

        $this->load();

        $this->assertNull($this->page->occupancy[1]['next']);
        $this->assertSame('2027-01-29', $this->page->occupancy[1]['nextUntil']->Format('Y-m-d'));
    }

    public function testUnavailableResourceHasNoNextReservableSlot(): void
    {
        Date::_SetNow(Date::Parse(dateString: '2026-12-31 16:30', timezone: 'UTC'));
        $this->resources[1]->ChangeStatus(ResourceStatus::UNAVAILABLE);

        $this->load();

        $this->assertNull($this->page->occupancy[1]['next']);
        $this->assertNull($this->page->occupancy[1]['nextUntil']);
    }

    public function testSearchTextIsTheNameLocationAndDescriptionAsPlainText(): void
    {
        $this->resources[1]->SetLocation('Edificio A');
        $this->resources[1]->SetDescription('<p>Sal&oacute;n&nbsp;grande</p><p>Caf&eacute; &amp; t&eacute;</p><script>alert(1)</script>');

        $this->load();

        $this->assertSame('Room 10 Edificio A Salón grande Café & té', $this->page->searchTexts[1]);
        $this->assertSame('Room 9', $this->page->searchTexts[2]);
    }

    public function testBindsOnlyTheResourceGroupsInUse(): void
    {
        $this->load();

        $this->assertSame([self::GROUP_ID], array_keys($this->page->resourceGroups));
    }

    public function testAttributesForAdministratorsAreLeftOut(): void
    {
        $this->load();

        $this->assertSame(
            [self::FLOOR_ATTRIBUTE, self::ACCESSIBLE_ATTRIBUTE],
            array_map(callback: fn (CustomAttribute $a) => $a->Id(), array: $this->page->attributes)
        );
    }

    public function testResourceAttributesKeepTheRawValueAndTheValueToShow(): void
    {
        $this->load();

        $values = array_map(
            callback: fn (array $item) => [$item['attribute']->Id(), $item['value'], $item['display']],
            array: $this->page->resourceAttributes[1]
        );
        $this->assertSame(
            [[self::FLOOR_ATTRIBUTE, '3', '3'], [self::ACCESSIBLE_ATTRIBUTE, '1', 'Yes']],
            $values
        );
    }

    public function testAttributeOfOtherResourcesDoesNotApply(): void
    {
        $this->load();

        $values = array_map(
            callback: fn (array $item) => [$item['attribute']->Id(), $item['display']],
            array: $this->page->resourceAttributes[2]
        );
        $this->assertSame([[self::FLOOR_ATTRIBUTE, null]], $values);
    }

    private function load(): void
    {
        $presenter = new CheckPresenter(
            page: $this->page,
            resourceRepository: $this->resourceRepository,
            scheduleRepository: $this->scheduleRepository,
            groupRepository: $this->groupRepository,
            attributeService: $this->attributeService,
            reservationRepository: $this->reservationRepository
        );
        $presenter->PageLoad();
    }

    private function addResource(int $id, string $name, int $scheduleId, ?int $typeId): BookableResource
    {
        $resource = BookableResource::CreateNew(resourceName: $name, scheduleId: $scheduleId);
        $resource->SetResourceId($id);
        $resource->ChangeStatus(ResourceStatus::AVAILABLE);
        if ($typeId !== null) {
            $resource->SetResourceTypeId($typeId);
        }
        $this->resources[$id] = $resource;

        return $resource;
    }

    private function reservation(int $resourceId, string $start, string $end, bool $pending = false): ReservationItemView
    {
        $reservation = new ReservationItemView(
            referenceNumber: 'ref',
            startDate: Date::Parse(dateString: $start, timezone: 'America/Chicago')->ToUtc(),
            endDate: Date::Parse(dateString: $end, timezone: 'America/Chicago')->ToUtc(),
            resourceName: 'resource',
            resourceId: $resourceId
        );
        $reservation->RequiresApproval = $pending;

        return $reservation;
    }

    private function blackout(int $resourceId, string $start, string $end): BlackoutItemView
    {
        return new BlackoutItemView(
            instanceId: 1,
            startDate: Date::Parse(dateString: $start, timezone: 'America/Chicago')->ToUtc(),
            endDate: Date::Parse(dateString: $end, timezone: 'America/Chicago')->ToUtc(),
            resourceId: $resourceId,
            ownerId: 1,
            scheduleId: self::MAIN_SCHEDULE,
            title: 'Maintenance',
            description: '',
            firstName: 'Ada',
            lastName: 'Admin',
            resourceName: 'resource',
            seriesId: 1,
            repeatOptions: '',
            repeatType: RepeatType::None
        );
    }

    private function useTwoHourPeriods(): void
    {
        $this->layout = new ScheduleLayout('UTC');
        $this->layout->AppendBlockedPeriod(startTime: new Time(hour: 0, minute: 0), endTime: new Time(hour: 6, minute: 0));
        for ($hour = 6; $hour < 22; $hour += 2) {
            $this->layout->AppendPeriod(startTime: new Time(hour: $hour, minute: 0), endTime: new Time(hour: $hour + 2, minute: 0));
        }
        $this->layout->AppendBlockedPeriod(startTime: new Time(hour: 22, minute: 0), endTime: new Time(hour: 0, minute: 0));
    }

    /**
     * The date and the times of the next reservable slot of a resource.
     */
    private function next(int $resourceId): ?string
    {
        $next = $this->page->occupancy[$resourceId]['next'];

        return $next === null ? null : $next['date']->Format('Y-m-d') . ' ' . $next['start'] . '–' . $next['end'];
    }

    private function useDailyLayout(): void
    {
        $this->layout = new ScheduleLayout('UTC');
        foreach (DayOfWeek::Days() as $day) {
            $this->layout->AppendPeriod(startTime: new Time(hour: 9, minute: 0), endTime: new Time(hour: 17, minute: 0), label: null, dayOfWeek: $day);
        }
        $this->layout->AppendPeriod(startTime: new Time(hour: 18, minute: 0), endTime: new Time(hour: 0, minute: 0), label: null, dayOfWeek: DayOfWeek::FRIDAY);
    }

    private function createLayout(): ScheduleLayout
    {
        $layout = new ScheduleLayout('UTC');
        $layout->AppendBlockedPeriod(startTime: new Time(hour: 0, minute: 0), endTime: new Time(hour: 8, minute: 0));
        $layout->AppendPeriod(startTime: new Time(hour: 8, minute: 0), endTime: new Time(hour: 20, minute: 0), label: 'Day');
        $layout->AppendBlockedPeriod(startTime: new Time(hour: 20, minute: 0), endTime: new Time(hour: 0, minute: 0));

        return $layout;
    }
}

class FakeCheckPage implements ICheckPage
{
    public array $resources = [];
    public array $schedules = [];
    public array $layouts = [];
    public array $timelines = [];
    public array $occupancy = [];
    public array $tree = [];
    public array $resourceTypes = [];
    public array $resourceGroups = [];
    public array $adminGroups = [];
    public array $statusReasons = [];
    public array $attributes = [];
    public array $resourceAttributes = [];
    public array $searchTexts = [];

    public function BindResources(array $resources): void
    {
        $this->resources = $resources;
    }

    public function BindSchedules(array $schedules): void
    {
        $this->schedules = $schedules;
    }

    public function BindLayouts(array $layouts): void
    {
        $this->layouts = $layouts;
    }

    public function BindTimelines(array $timelines): void
    {
        $this->timelines = $timelines;
    }

    public function BindOccupancy(array $occupancy): void
    {
        $this->occupancy = $occupancy;
    }

    public function BindTree(array $tree): void
    {
        $this->tree = $tree;
    }

    public function BindResourceTypes(array $resourceTypes): void
    {
        $this->resourceTypes = $resourceTypes;
    }

    public function BindResourceGroups(array $resourceGroups): void
    {
        $this->resourceGroups = $resourceGroups;
    }

    public function BindAdminGroups(array $groups): void
    {
        $this->adminGroups = $groups;
    }

    public function BindStatusReasons(array $reasons): void
    {
        $this->statusReasons = $reasons;
    }

    public function BindAttributeFilters(array $attributes): void
    {
        $this->attributes = $attributes;
    }

    public function BindResourceAttributes(array $values): void
    {
        $this->resourceAttributes = $values;
    }

    public function BindSearchTexts(array $texts): void
    {
        $this->searchTexts = $texts;
    }
}
