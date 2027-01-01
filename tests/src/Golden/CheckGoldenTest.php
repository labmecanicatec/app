<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use BookableResource;
use CheckPresenter;
use CustomAttribute;
use CustomAttributeCategory;
use CustomAttributeTypes;
use Date;
use DayOfWeek;
use FakeSchedule;
use GroupItemView;
use PeakTimes;
use PHPUnit\Framework\Attributes\DataProvider;
use ResourceGroup;
use ResourceStatus;
use ResourceStatusReason;
use ResourceType;
use Schedule;
use ScheduleLayout;
use ScheduleStyle;
use Time;
use TimeInterval;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'Pages/CheckPage.php');
require_once(ROOT_DIR . 'tests/fakes/FakeSchedule.php');

/**
 * The page "Resources and schedules", check.php.
 */
class CheckGoldenTest extends GoldenTemplateTestCase
{
    private const TIMEZONE = 'America/New_York';

    private const SCHEDULE_ID = 1;

    private const OTHER_SCHEDULE_ID = 2;

    private const EMPTY_SCHEDULE_ID = 3;

    private const TYPE_ID = 7;

    private const GROUP_ID = 5;

    private const ADMIN_GROUP_ID = 9;

    private const REASON_ID = 4;

    private const TEXT_ATTRIBUTE = 20;

    private const CHECKBOX_ATTRIBUTE = 21;

    private const LIST_ATTRIBUTE = 22;

    protected function setUp(): void
    {
        parent::setUp();

        Date::_SetNow(Date::Parse(dateString: '2026-12-31 09:00', timezone: self::TIMEZONE));
    }

    protected function tearDown(): void
    {
        Date::_ResetNow();

        parent::tearDown();
    }

    public function testPage(): void
    {
        $this->assertEnginesMatch(templateName: 'Check/check', vars: self::variables() + self::pageVariables());
    }

    public function testContentWithCredits(): void
    {
        $this->assertEnginesMatch(
            templateName: 'Check/check-content',
            vars: ['CreditsEnabled' => true] + self::variables()
        );
    }

    public function testContentWithDailyLayouts(): void
    {
        $this->assertEnginesMatch(
            templateName: 'Check/check-content',
            vars: self::variables(layoutKind: 'daily')
        );
    }

    public function testContentWithACustomLayout(): void
    {
        $this->assertEnginesMatch(
            templateName: 'Check/check-content',
            vars: self::variables(layoutKind: 'custom')
        );
    }

    #[DataProvider('nextSlots')]
    public function testNextReservableSlot(string $nextSlot): void
    {
        $this->assertEnginesMatch(
            templateName: 'Check/check-content',
            vars: self::variables(nextSlot: $nextSlot)
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nextSlots(): array
    {
        return [
            'today' => ['today'],
            'tomorrow' => ['tomorrow'],
            'later with a label' => ['later'],
            'none until a date' => ['until'],
            'none' => ['none'],
        ];
    }

    public function testNoResource(): void
    {
        $vars = [
            'Resources' => [],
            'Schedules' => [],
            'Tree' => [],
            'ResourceGroups' => [],
            'AttributeFilters' => [],
        ] + self::variables();

        $this->assertEnginesMatch(templateName: 'Check/check-content', vars: $vars);
    }

    /**
     * @param string $layoutKind single, daily or custom
     * @param string $nextSlot today, tomorrow, later, until or none
     * @return array<string, mixed>
     */
    private static function variables(string $layoutKind = 'single', string $nextSlot = 'later'): array
    {
        $schedule = new FakeSchedule(id: self::SCHEDULE_ID, name: 'Main &amp; <i>North</i>, east', isDefault: true);
        $schedule->SetAvailability(
            start: Date::Parse(dateString: '2026-01-01', timezone: self::TIMEZONE),
            end: Date::Parse(dateString: '2027-12-31', timezone: self::TIMEZONE)
        );
        $schedule->SetAdminGroupId(self::ADMIN_GROUP_ID);
        $schedule->EnableSubscription();
        $schedule->SetTotalConcurrentReservations(3);
        $schedule->SetMaxResourcesPerReservation(2);
        $other = new FakeSchedule(id: self::OTHER_SCHEDULE_ID, name: 'Other');
        $other->SetWeekdayStart(Schedule::Today);
        $empty = new FakeSchedule(id: self::EMPTY_SCHEDULE_ID, name: 'Empty');

        $layouts = [];
        $timelines = [];
        foreach ([self::SCHEDULE_ID, self::OTHER_SCHEDULE_ID, self::EMPTY_SCHEDULE_ID] as $scheduleId) {
            [$layouts[$scheduleId], $timelines[$scheduleId]] = self::layout(kind: $layoutKind);
        }

        $room = BookableResource::CreateNew(resourceName: 'Room &amp; <b>A</b>', scheduleId: self::SCHEDULE_ID);
        $room->SetResourceId(1);
        $room->ChangeStatus(ResourceStatus::AVAILABLE);
        $room->SetResourceTypeId(self::TYPE_ID);
        $room->SetMaxParticipants(12);
        $room->SetRequiresApproval(true);
        $room->SetAllowMultiday(true);
        $room->SetLocation('Building &amp; <i>A</i>');
        $room->SetContact('Ann O&#039;Neil');
        $room->SetDescription('<em>Quiet</em> room<script>alert(1)</script>');
        $room->SetNotes('Bring &amp; <b>return</b> keys');
        $room->SetImage('room-front.jpg');
        $room->SetImages(['room-side.jpg', 'room-back.jpg']);
        $room->SetColor('#336699');
        $room->SetAdminGroupId(self::ADMIN_GROUP_ID);
        $room->SetResourceGroupIds([self::GROUP_ID]);
        $room->SetMinLength(TimeInterval::FromMinutes(30)->TotalSeconds());
        $room->SetMaxLength(TimeInterval::FromHours(4)->TotalSeconds());
        $room->SetMinNoticeAdd(TimeInterval::FromHours(2)->TotalSeconds());
        $room->SetMinNoticeUpdate(TimeInterval::FromHours(1)->TotalSeconds());
        $room->SetMinNoticeDelete(TimeInterval::FromHours(1)->TotalSeconds());
        $room->SetMaxNotice(TimeInterval::FromDays(30)->TotalSeconds());
        $room->SetBufferTime(TimeInterval::FromMinutes(15)->TotalSeconds());
        $room->SetAutoAssign(true);
        $room->SetCheckin(enabled: true, autoReleaseMinutes: 10);
        $room->SetCreditsPerSlot(2);
        $room->SetPeakCreditsPerSlot(3);
        $room->EnableSubscription();
        $desk = BookableResource::CreateNew(resourceName: 'Desk', scheduleId: self::SCHEDULE_ID);
        $desk->SetResourceId(2);
        $desk->ChangeStatus(statusId: ResourceStatus::UNAVAILABLE, statusReasonId: self::REASON_ID);
        $desk->SetImage('desk.jpg');
        $desk->SetColor('red;background-image:url(x)');
        $lamp = BookableResource::CreateNew(resourceName: 'Lamp', scheduleId: self::OTHER_SCHEDULE_ID);
        $lamp->SetResourceId(3);
        $lamp->ChangeStatus(ResourceStatus::AVAILABLE);

        $textAttribute = self::attribute(id: self::TEXT_ATTRIBUTE, type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, possibleValues: null);
        $checkboxAttribute = self::attribute(id: self::CHECKBOX_ATTRIBUTE, type: CustomAttributeTypes::CHECKBOX, possibleValues: null);
        $listAttribute = self::attribute(id: self::LIST_ATTRIBUTE, type: CustomAttributeTypes::SELECT_LIST, possibleValues: 'Big &amp; red,Small');

        $adminGroup = new GroupItemView(groupId: self::ADMIN_GROUP_ID, groupName: 'Admins &amp; <i>staff</i>');

        $occupancy = [
            1 => [
                'busy' => [
                    ['start' => '09:00', 'end' => '10:00', 'kind' => CheckPresenter::RESERVED],
                    ['start' => '10:00', 'end' => '11:00', 'kind' => CheckPresenter::PENDING],
                    ['start' => '11:00', 'end' => '12:00', 'kind' => CheckPresenter::BLACKOUT],
                ],
                'next' => self::nextSlot(kind: $nextSlot),
                'nextUntil' => $nextSlot === 'until' ? Date::Parse(dateString: '2027-01-29', timezone: self::TIMEZONE) : null,
            ],
            2 => ['busy' => [], 'next' => null, 'nextUntil' => null],
            3 => ['busy' => [], 'next' => null, 'nextUntil' => null],
        ];

        return [
            'Resources' => [1 => $room, 2 => $desk, 3 => $lamp],
            'Schedules' => [self::SCHEDULE_ID => $schedule, self::OTHER_SCHEDULE_ID => $other, self::EMPTY_SCHEDULE_ID => $empty],
            'Layouts' => $layouts,
            'Timelines' => $timelines,
            'Occupancy' => $occupancy,
            'Tree' => [
                self::SCHEDULE_ID => ['schedule' => $schedule, 'resources' => [$room, $desk]],
                self::OTHER_SCHEDULE_ID => ['schedule' => $other, 'resources' => [$lamp]],
                self::EMPTY_SCHEDULE_ID => ['schedule' => $empty, 'resources' => []],
            ],
            'ResourceTypes' => [self::TYPE_ID => new ResourceType(id: self::TYPE_ID, name: 'Room &amp; <i>hall</i>', description: '')],
            'ResourceGroups' => [self::GROUP_ID => new ResourceGroup(id: self::GROUP_ID, name: 'Floor &amp; <i>1</i>')],
            'AdminGroups' => [self::ADMIN_GROUP_ID => $adminGroup],
            'StatusReasons' => [self::REASON_ID => new ResourceStatusReason(
                id: self::REASON_ID,
                statusId: ResourceStatus::UNAVAILABLE,
                description: 'Broken &amp; <i>waiting</i>'
            )],
            'AttributeFilters' => [$textAttribute, $checkboxAttribute, $listAttribute],
            'ResourceAttributes' => [
                1 => [
                    ['attribute' => $textAttribute, 'value' => 'Top &amp; <i>3</i>', 'display' => 'Top &amp; <i>3</i>'],
                    ['attribute' => $checkboxAttribute, 'value' => '', 'display' => null],
                ],
                2 => [],
                3 => [],
            ],
            'SearchTexts' => [1 => 'Room & <b>A</b> Building "A"', 2 => 'Desk', 3 => 'Lamp'],
            'DayNames' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            'Months' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
            'StyleNames' => [ScheduleStyle::Standard->value => 'Standard'],
            'Timezone' => self::TIMEZONE,
            'Path' => '/Web/',
            'ScriptUrl' => 'https://booking.example.test/Web?a=1&b=2',
            'CreditsEnabled' => false,
        ];
    }

    /**
     * @param string $kind single, daily or custom
     * @return array{ScheduleLayout, list<array<string, mixed>>}
     */
    private static function layout(string $kind): array
    {
        $layout = $kind === 'custom'
            ? new class (self::TIMEZONE) extends ScheduleLayout {
                public function UsesCustomLayout()
                {
                    return true;
                }
            }
        : new ScheduleLayout(self::TIMEZONE);
        $layout->ChangePeakTimes(new PeakTimes(
            allDay: false,
            beginTime: '08:00',
            endTime: '12:00',
            everyDay: false,
            weekdays: [DayOfWeek::MONDAY, DayOfWeek::FRIDAY],
            allYear: false,
            beginDay: 1,
            beginMonth: 3,
            endDay: 30,
            endMonth: 6
        ));

        $segments = [
            ['start' => '00:00', 'end' => '06:00', 'label' => '', 'reservable' => false],
            ['start' => '06:00', 'end' => '12:00', 'label' => 'Morning &amp; <i>early</i>', 'reservable' => true],
            ['start' => '12:00', 'end' => '24:00', 'label' => '', 'reservable' => true],
        ];
        $timeline = [];
        foreach ($kind === 'single' ? [null] : DayOfWeek::Days() as $day) {
            $layout->AppendBlockedPeriod(startTime: new Time(hour: 0, minute: 0), endTime: new Time(hour: 6, minute: 0), label: 'Night', dayOfWeek: $day);
            $layout->AppendPeriod(startTime: new Time(hour: 6, minute: 0), endTime: new Time(hour: 12, minute: 0), label: 'Morning &amp; <i>early</i>', dayOfWeek: $day);
            $layout->AppendPeriod(startTime: new Time(hour: 12, minute: 0), endTime: new Time(hour: 0, minute: 0), label: null, dayOfWeek: $day);
            $timeline[] = [
                'day' => $day ?? DayOfWeek::THURSDAY,
                'today' => $day === DayOfWeek::THURSDAY,
                'segments' => $day === DayOfWeek::SUNDAY ? [] : $segments,
            ];
        }

        return [$layout, $timeline];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function nextSlot(string $kind): ?array
    {
        if ($kind === 'until' || $kind === 'none') {
            return null;
        }

        return [
            'date' => Date::Parse(
                dateString: match ($kind) {
                    'today' => '2026-12-31',
                    'tomorrow' => '2027-01-01',
                    default => '2027-01-04',
                },
                timezone: self::TIMEZONE
            ),
            'today' => $kind === 'today',
            'tomorrow' => $kind === 'tomorrow',
            'start' => '14:00',
            'end' => '16:00',
            'label' => $kind === 'later' ? 'Afternoon &amp; <i>late</i>' : '',
            'utc' => '2027-01-04 19:00',
        ];
    }

    private static function attribute(int $id, int $type, ?string $possibleValues): CustomAttribute
    {
        return new CustomAttribute(
            id: $id,
            label: 'Size &amp; <i>color</i>',
            type: $type,
            category: CustomAttributeCategory::RESOURCE,
            regex: null,
            required: false,
            possibleValues: $possibleValues,
            sortOrder: $id
        );
    }
}
