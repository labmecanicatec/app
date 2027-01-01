<?php

require_once(ROOT_DIR . 'Pages/SecurePage.php');
require_once(ROOT_DIR . 'Presenters/CheckPresenter.php');

interface ICheckPage
{
    /**
     * @param array<int, BookableResource> $resources by resource id
     */
    public function BindResources(array $resources): void;

    /**
     * @param array<int, Schedule> $schedules by schedule id
     */
    public function BindSchedules(array $schedules): void;

    /**
     * @param array<int, IScheduleLayout> $layouts by schedule id
     */
    public function BindLayouts(array $layouts): void;

    /**
     * Rows of each schedule: one for every day, or one for each day its
     * schedule page shows with daily or custom layouts.
     *
     * @param array<int, list<array{day: int|null, today: bool, segments: list<array{start: string, end: string, label: string, reservable: bool}>}>> $timelines
     */
    public function BindTimelines(array $timelines): void;

    /**
     * The reservations and blackouts of today of each resource, and the
     * next slot it can be booked in with the last day looked at, by
     * resource id.
     *
     * @param array<int, array{busy: list<array{start: string, end: string, kind: string}>, next: array{date: Date, today: bool, tomorrow: bool, start: string, end: string, label: string, utc: string}|null, nextUntil: Date|null}> $occupancy
     */
    public function BindOccupancy(array $occupancy): void;

    /**
     * @param array<int, array{schedule: Schedule, resources: list<BookableResource>}> $tree by schedule id
     */
    public function BindTree(array $tree): void;

    /**
     * @param array<int, ResourceType> $resourceTypes by resource type id
     */
    public function BindResourceTypes(array $resourceTypes): void;

    /**
     * @param array<int, ResourceGroup> $resourceGroups by resource group id
     */
    public function BindResourceGroups(array $resourceGroups): void;

    /**
     * @param array<int, GroupItemView> $groups by group id
     */
    public function BindAdminGroups(array $groups): void;

    /**
     * @param array<int, ResourceStatusReason> $reasons by reason id
     */
    public function BindStatusReasons(array $reasons): void;

    /**
     * @param list<CustomAttribute> $attributes
     */
    public function BindAttributeFilters(array $attributes): void;

    /**
     * @param array<int, list<array{attribute: CustomAttribute, value: string, display: string|null}>> $values by resource id
     */
    public function BindResourceAttributes(array $values): void;

    /**
     * The plain text the search box looks in, by resource id.
     *
     * @param array<int, string> $texts
     */
    public function BindSearchTexts(array $texts): void;
}

/**
 * The read-only page that shows every schedule and every resource that is
 * not hidden together, the same for every user.
 */
class CheckPage extends SecurePage implements ICheckPage
{
    public const TEMPLATE = 'Check/check.tpl';

    private CheckPresenter $presenter;

    public function __construct()
    {
        parent::__construct('ResourcesAndSchedules');

        $this->presenter = new CheckPresenter(
            page: $this,
            resourceRepository: new ResourceRepository(),
            scheduleRepository: new ScheduleRepository(),
            groupRepository: new GroupRepository(),
            attributeService: new AttributeService(new AttributeRepository()),
            reservationRepository: new ReservationViewRepository()
        );
    }

    public function PageLoad()
    {
        $this->presenter->PageLoad();

        $resources = Resources::GetInstance();
        $this->Set(var: 'DayNames', value: $resources->GetDays('full'));
        $this->Set(var: 'Months', value: $resources->GetMonths('full'));
        $this->Set(var: 'StyleNames', value: [
            ScheduleStyle::Standard->value => $resources->GetString('Standard'),
            ScheduleStyle::Wide->value => $resources->GetString('Wide'),
            ScheduleStyle::Tall->value => $resources->GetString('Tall'),
            ScheduleStyle::CondensedWeek->value => $resources->GetString('Week'),
        ]);

        $this->Display(self::TEMPLATE);
    }

    public function BindResources(array $resources): void
    {
        $this->Set(var: 'Resources', value: $resources);
    }

    public function BindSchedules(array $schedules): void
    {
        $this->Set(var: 'Schedules', value: $schedules);
    }

    public function BindLayouts(array $layouts): void
    {
        $this->Set(var: 'Layouts', value: $layouts);
    }

    public function BindTimelines(array $timelines): void
    {
        $this->Set(var: 'Timelines', value: $timelines);
    }

    public function BindOccupancy(array $occupancy): void
    {
        $this->Set(var: 'Occupancy', value: $occupancy);
    }

    public function BindTree(array $tree): void
    {
        $this->Set(var: 'Tree', value: $tree);
    }

    public function BindResourceTypes(array $resourceTypes): void
    {
        $this->Set(var: 'ResourceTypes', value: $resourceTypes);
    }

    public function BindResourceGroups(array $resourceGroups): void
    {
        $this->Set(var: 'ResourceGroups', value: $resourceGroups);
    }

    public function BindAdminGroups(array $groups): void
    {
        $this->Set(var: 'AdminGroups', value: $groups);
    }

    public function BindStatusReasons(array $reasons): void
    {
        $this->Set(var: 'StatusReasons', value: $reasons);
    }

    public function BindAttributeFilters(array $attributes): void
    {
        $this->Set(var: 'AttributeFilters', value: $attributes);
    }

    public function BindResourceAttributes(array $values): void
    {
        $this->Set(var: 'ResourceAttributes', value: $values);
    }

    public function BindSearchTexts(array $texts): void
    {
        $this->Set(var: 'SearchTexts', value: $texts);
    }
}
