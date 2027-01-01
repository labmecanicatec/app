{*
    The read-only view of the schedules and the resources of the user.
    Without JavaScript every panel is shown one after the other; check.js
    shows one view at a time, chosen by the address fragment:
    #schedule-{id}, #schedule-{id}-type-{typeId} or #resource-{id}.
    The check-* classes only mark elements for check.js and the tests: the
    page is styled with Bootstrap alone. check-content.twig renders the same
    page: change both.
*}

{* The page shows no hidden resource. The icons are the ones of the resource pages *}
{function name=check_status resource=null StatusReasons=[] textHidden=false}
    <span class="d-inline-flex align-items-center gap-1">
        <i class="bi {if $resource->IsAvailable()}bi-check-circle-fill text-success{else}bi-exclamation-circle-fill text-warning{/if}" aria-hidden="true"></i>
        <span class="{if $textHidden}visually-hidden{else}small{/if}">{if $resource->IsAvailable()}{translate key=Available}{else}{translate key=Unavailable}{/if}{if $resource->GetStatusReasonId() !== null && isset($StatusReasons[$resource->GetStatusReasonId()])} · {$StatusReasons[$resource->GetStatusReasonId()]->Description()|escape:'html':'UTF-8':false}{/if}</span>
    </span>
{/function}

{* The days the schedule shows, by name, with their reservable periods *}
{function name=check_day_list rows=[] DayNames=[]}
    <dl class="check-days row small mb-0">
        {foreach $rows as $row}
            <dt class="col-sm-4 {if $row.today}fw-bold{else}text-body-secondary fw-normal{/if}">{$DayNames[$row.day]}</dt>
            <dd class="col-sm-8">{call name=check_segments segments=$row.segments}</dd>
        {/foreach}
    </dl>
{/function}

{function name=check_peak_times layout=null DayNames=[] Months=[]}
    {if $layout->HasPeakTimesDefined()}
        {$peak = $layout->GetPeakTimes()}
        {if $peak->IsAllDay()}{translate key=AllDay}{else}{translate key=Between} {formatdate date=$peak->GetBeginTime() key=period_time} – {formatdate date=$peak->GetEndTime() key=period_time}{/if}

        <br>{if $peak->IsEveryDay()}{translate key=Everyday}{else}{foreach $peak->GetWeekdays() as $day}{$DayNames[$day]}{if !$day@last}, {/if}{/foreach}{/if}

        <br>{if $peak->IsAllYear()}{translate key=AllYear}{else}{$Months[$peak->GetBeginMonth() - 1]} {$peak->GetBeginDay()} – {$Months[$peak->GetEndMonth() - 1]} {$peak->GetEndDay()}{/if}

    {else}
        {translate key=None}
    {/if}
{/function}

{function name=check_segments segments=[]}
    {$shown = []}
    {foreach $segments as $segment}{if $segment.reservable}{if $segment.label}{$shown[] = "`$segment.start` – `$segment.end` `$segment.label`"}{else}{$shown[] = "`$segment.start` – `$segment.end`"}{/if}{/if}{/foreach}
    {if empty($shown)}{translate key=None}{else}{$shown|join:', '|escape:'html':'UTF-8':false}{/if}

{/function}

{* The date and the times of the next slot the resource can be booked in, a link to its schedule on that date showing only the resource *}
{function name=check_next_slot occupancy=[] resource=null DayNames=[] Path=''}
{if !$resource->IsAvailable()}{translate key=Unavailable}{elseif !empty($occupancy.next)}{$next = $occupancy.next}<a class="check-next-link link-primary" href="{$Path}{Pages::SCHEDULE}?{QueryStringKeys::SCHEDULE_ID}={$resource->GetScheduleId()}&amp;{QueryStringKeys::RESOURCE_ID}={$resource->GetResourceId()}&amp;{QueryStringKeys::START_DATE}={$next.date->Format('Y-m-d')}" title="{translate key=ViewSchedule}"><i class="bi bi-calendar-week me-1" aria-hidden="true"></i><span class="check-next-date">{if $next.today}{translate key=Today}{elseif !empty($next.tomorrow)}{translate key=Tomorrow}{else}{$DayNames[$next.date->Weekday()]} {formatdate date=$next.date timezone=$next.date->Timezone() key=general_date}{/if}</span>
            · {$next.start} – {$next.end}{if $next.label} · {$next.label|escape:'html':'UTF-8':false}{/if}<span class="visually-hidden"> · {translate key=ViewSchedule}</span></a>{elseif !empty($occupancy.nextUntil)}{capture assign=until}{formatdate date=$occupancy.nextUntil timezone=$occupancy.nextUntil->Timezone() key=general_date}{/capture}{translate key=NoReservableSlotUntil args=[$until]}{else}{translate key=None}{/if}{/function}

{function name=check_busy busy=[]}
    {if empty($busy)}
        <p class="small mb-0">{translate key=NothingBookedToday}</p>
    {else}
        <ul class="list-unstyled small mb-0">
            {foreach $busy as $interval}
                <li>{$interval.start} – {$interval.end} · {if $interval.kind == 'reserved'}{translate key=Reserved}{elseif $interval.kind == 'pending'}{translate key=Pending}{elseif $interval.kind == 'blackout'}{translate key=BlackoutTime}{/if}</li>
            {/foreach}
        </ul>
    {/if}
{/function}

{* The default image first, then the others. Every image fits whole in a frame of the same size, so that a tall image is not taller than the others and the carousel keeps its height; an image of a panel not shown loads when the panel is *}
{function name=check_images resource=null}
    {$images = []}
    {if $resource->GetImage() !== null && $resource->GetImage() !== ''}{$images[] = $resource->GetImage()}{/if}
    {foreach $resource->GetImages() as $image}{if $image !== null && $image !== ''}{$images[] = $image}{/if}{/foreach}
    {$carouselId = "check-images-`$resource->GetId()`"}
    {if count($images) == 1}
        <div class="check-image ratio ratio-4x3 rounded overflow-hidden bg-body-tertiary">
            <img class="object-fit-contain" src="{resource_image image=$images[0]}" alt="" loading="lazy">
        </div>
    {elseif count($images) > 1}
        <div id="{$carouselId}" class="carousel slide">
            <div class="carousel-indicators">
                {foreach $images as $image}
                    <button type="button" data-bs-target="#{$carouselId}" data-bs-slide-to="{$image@index}"
                        {if $image@first}class="active" aria-current="true"{/if}
                        aria-label="{translate key=Image} {$image@iteration}"></button>
                {/foreach}
            </div>
            <div class="carousel-inner rounded bg-body-tertiary">
                {foreach $images as $image}
                    <div class="carousel-item{if $image@first} active{/if}">
                        <div class="check-image ratio ratio-4x3">
                            <img class="object-fit-contain" src="{resource_image image=$image}" alt="" loading="lazy">
                        </div>
                    </div>
                {/foreach}
            </div>
            <button class="carousel-control-prev" type="button" data-bs-target="#{$carouselId}" data-bs-slide="prev">
                <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                <span class="visually-hidden">{translate key=Back}</span>
            </button>
            <button class="carousel-control-next" type="button" data-bs-target="#{$carouselId}" data-bs-slide="next">
                <span class="carousel-control-next-icon" aria-hidden="true"></span>
                <span class="visually-hidden">{translate key=Next}</span>
            </button>
        </div>
    {/if}
{/function}

{* The colour is free text set by an administrator: only a hex colour reaches the style attribute *}
{function name=check_color resource=null}
    {if $resource->GetColor() !== '' && $resource->GetColor()|regex_replace:'/^#(?:[0-9a-f]{3}){1,2}$/i':'' === ''}
        <span class="d-inline-block p-2 rounded border flex-shrink-0" style="background-color: {$resource->GetColor()}" aria-hidden="true"></span>
    {/if}
{/function}

{function name=check_periods layout=null day=null reservable=true}
    {$shown = []}
    {foreach $layout->GetSlots($day) as $period}{if $period->IsReservable() == $reservable}{if $period->IsLabelled()}{$shown[] = "`$period->Start->Format('H:i')` – `$period->End->Format('H:i')` `$period->Label`"}{else}{$shown[] = "`$period->Start->Format('H:i')` – `$period->End->Format('H:i')`"}{/if}{/if}{/foreach}
    {if empty($shown)}{translate key=None}{else}{$shown|join:', '|escape:'html':'UTF-8':false}{/if}

{/function}

{* check.js fills in the %s placeholders: each one is translated into itself *}
<div id="page-check" class="admin-page"
    data-text-showing="{translate key=ShowingXToYOfZ args='%s,%s,%s'}"
    data-text-page="{translate key=PageXOfY args='%s,%s'}"
    data-text-count="{translate key=ResourceCountX args='%s'}"
    data-text-remove-filter="{translate key=RemoveFilterX args='%s'}"
    data-text-more-filters="{translate key=MoreFilters}"
    data-text-fewer-filters="{translate key=FewerFilters}"
    data-text-all-resources="{translate key=AllResources}">

    <div class="clearfix border-bottom mb-3">
        <h1 class="float-start">{translate key=ResourcesAndSchedules}</h1>
    </div>

    <div class="accordion mb-3">
        <div class="accordion-item shadow">
            <h2 class="accordion-header">
                <button class="accordion-button link-primary fw-bold" type="button" data-bs-toggle="collapse"
                    data-bs-target="#check-filters-content" aria-expanded="true" aria-controls="check-filters-content">
                    <i class="bi bi-funnel-fill me-1" aria-hidden="true"></i>{translate key=Filter}
                </button>
            </h2>
            <div id="check-filters-content" class="accordion-collapse collapse show">
                <form id="check-filters" class="accordion-body" role="search" action="#">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-lg-4">
                            <label for="check-search" class="form-label fw-bold mb-1">{translate key=Search}</label>
                            <input type="search" id="check-search" class="form-control form-control-sm" data-filter="search"
                                placeholder="{translate key=CheckSearchPlaceholder}">
                        </div>
                        <div class="col-12 col-sm-6 col-lg">
                            <label for="check-schedule" class="form-label fw-bold mb-1">{translate key=Schedule}</label>
                            <select id="check-schedule" class="form-select form-select-sm" data-filter="schedule">
                                <option value="">{translate key=AllSchedules}</option>
                                {foreach $Schedules as $schedule}
                                    <option value="{$schedule->GetId()}">{$schedule->GetName()|escape:'html':'UTF-8':false}</option>
                                {/foreach}
                            </select>
                        </div>
                        <div class="col-12 col-sm-6 col-lg">
                            <label for="check-type" class="form-label fw-bold mb-1">{translate key=ResourceType}</label>
                            <select id="check-type" class="form-select form-select-sm" data-filter="type">
                                <option value="">{translate key=AllResourceTypes}</option>
                                {foreach $ResourceTypes as $type}
                                    <option value="{$type->Id()}">{$type->Name()|escape:'html':'UTF-8':false}</option>
                                {/foreach}
                                <option value="0">{translate key=NoResourceTypeLabel}</option>
                            </select>
                        </div>
                        {if !empty($ResourceGroups)}
                            <div class="col-12 col-sm-6 col-lg">
                                <label for="check-group" class="form-label fw-bold mb-1">{translate key=ResourceGroups}</label>
                                <select id="check-group" class="form-select form-select-sm" data-filter="group">
                                    <option value="">{translate key=AllResourceGroups}</option>
                                    {foreach $ResourceGroups as $group}
                                        <option value="{$group->id}">{$group->name|escape:'html':'UTF-8':false}</option>
                                    {/foreach}
                                </select>
                            </div>
                        {/if}
                        <div class="col-12 col-sm-auto">
                            <button type="button" id="check-more-toggle" class="btn btn-outline-secondary btn-sm w-100"
                                aria-expanded="true" aria-controls="check-more-filters">{translate key=FewerFilters}</button>
                        </div>
                    </div>

                    <div id="check-more-filters" class="row g-2 mt-2 pt-2 border-top">
                        <div class="col-12 col-sm-6 col-lg-3">
                            <label for="check-capacity" class="form-label fw-bold mb-1">{translate key=MinimumCapacity}</label>
                            <input type="number" min="0" id="check-capacity" class="form-control form-control-sm" data-filter="capacity"
                                placeholder="{translate key=AnyValue}">
                        </div>
                        <div class="col-12 col-sm-6 col-lg-3">
                            <label for="check-approval" class="form-label fw-bold mb-1">{translate key=RequiresApproval}</label>
                            <select id="check-approval" class="form-select form-select-sm" data-filter="approval">
                                <option value="">{translate key=AnyValue}</option>
                                <option value="1">{translate key=Yes}</option>
                                <option value="0">{translate key=No}</option>
                            </select>
                        </div>
                        {foreach $AttributeFilters as $attribute}
                            {$attributeId = "check-attribute-`$attribute->Id()`"}
                            <div class="col-12 col-sm-6 col-lg-3">
                                <label for="{$attributeId}" class="form-label fw-bold mb-1">{$attribute->Label()|escape:'html':'UTF-8':false}</label>
                                {if $attribute->Type() == CustomAttributeTypes::SELECT_LIST}
                                    <select id="{$attributeId}" class="form-select form-select-sm" data-filter="attribute"
                                        data-attribute-id="{$attribute->Id()}" data-match="exact">
                                        <option value="">{translate key=AnyValue}</option>
                                        {foreach $attribute->PossibleValueList() as $possibleValue}
                                            <option value="{$possibleValue|escape:'html':'UTF-8':false}">{$possibleValue|escape:'html':'UTF-8':false}</option>
                                        {/foreach}
                                    </select>
                                {elseif $attribute->Type() == CustomAttributeTypes::CHECKBOX}
                                    <select id="{$attributeId}" class="form-select form-select-sm" data-filter="attribute"
                                        data-attribute-id="{$attribute->Id()}" data-match="exact">
                                        <option value="">{translate key=AnyValue}</option>
                                        <option value="1">{translate key=Yes}</option>
                                    </select>
                                {else}
                                    <input type="text" id="{$attributeId}" class="form-control form-control-sm" data-filter="attribute"
                                        data-attribute-id="{$attribute->Id()}" data-match="contains"
                                        placeholder="{translate key=AnyValue}">
                                {/if}
                            </div>
                        {/foreach}
                    </div>

                    {* hidden goes on a wrapper: d-flex is !important, so it would show the element anyway *}
                    <div id="check-chips" class="mt-3" hidden>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <ul class="check-chip-list list-unstyled d-flex flex-wrap gap-2 mb-0"></ul>
                            <button type="button" class="btn btn-link btn-sm link-primary p-0" data-action="clear-filters">{translate key=ClearAllFilters}</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="row g-3 align-items-start">
        <div class="col-12 col-lg-3">
            <nav class="check-tree card shadow" aria-label="{translate key=Schedules}">
                <div class="list-group list-group-flush rounded">
                    <a class="check-tree-item list-group-item list-group-item-action d-flex justify-content-between align-items-center fw-semibold" href="#">
                        <span>{translate key=AllResources}</span>
                        <span class="badge text-bg-light rounded-pill">{$Resources|count}</span>
                    </a>
                    {foreach $Tree as $node}
                        {$scheduleId = $node.schedule->GetId()}
                        <div class="d-flex align-items-stretch border-top">
                            {if empty($node.resources)}
                                <span class="btn btn-link px-2 invisible" aria-hidden="true"><i class="bi bi-chevron-down"></i></span>
                            {else}
                                <button type="button" class="check-tree-toggle btn btn-link text-body-secondary px-2" aria-expanded="true"
                                    aria-controls="check-tree-resources-{$scheduleId}"
                                    aria-label="{translate key=ResourcesOfX args=[$node.schedule->GetName()|escape:'html':'UTF-8':false]}">
                                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                                </button>
                            {/if}
                            <a class="check-tree-item list-group-item list-group-item-action border-0 ps-1 d-flex justify-content-between align-items-center"
                                href="#schedule-{$scheduleId}">
                                <span>{$node.schedule->GetName()|escape:'html':'UTF-8':false}</span>
                                <span class="badge text-bg-light rounded-pill">{$node.resources|count}</span>
                            </a>
                        </div>
                        <div class="list-group list-group-flush" id="check-tree-resources-{$scheduleId}">
                            {foreach $node.resources as $resource}
                                <a class="check-tree-item list-group-item list-group-item-action border-0 ps-5 small d-flex align-items-center gap-2"
                                    href="#resource-{$resource->GetId()}">
                                    {call name=check_status resource=$resource StatusReasons=$StatusReasons textHidden=true}
                                    <span class="text-truncate">{$resource->GetName()|escape:'html':'UTF-8':false}</span>
                                </a>
                            {/foreach}
                        </div>
                    {/foreach}
                </div>
                {if empty($Tree)}
                    <p class="text-body-secondary m-3">{translate key=NoResourcesToView}</p>
                {/if}
            </nav>
        </div>

        <div class="col-12 col-lg-9 d-flex flex-column gap-3">
            {foreach $Schedules as $schedule}
                {$scheduleId = $schedule->GetId()}
                {$layout = $Layouts[$scheduleId]}
                {$weekdayStart = $schedule->GetWeekdayStart()}
                <section class="check-panel card card-body shadow" id="schedule-{$scheduleId}"
                    data-schedule-id="{$scheduleId}" aria-labelledby="schedule-{$scheduleId}-name">
                    <span class="small text-uppercase fw-semibold text-body-secondary">{translate key=Schedule}</span>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <h2 class="h4 mb-0" id="schedule-{$scheduleId}-name">{$schedule->GetName()|escape:'html':'UTF-8':false}</h2>
                        {if $schedule->GetIsDefault()}
                            <span class="badge bg-primary">{translate key=DefaultSchedule}</span>
                        {/if}
                    </div>
                    {capture assign=startDay}{if $weekdayStart == Schedule::Today}{translate key=Today}{else}{$DayNames[$weekdayStart]}{/if}{/capture}
                    <p>{translate key=LayoutDescription args=[$startDay, $schedule->GetDaysVisible()]}</p>

                    <div class="row g-4">
                        <div class="col-12 col-xl-6">
                            <h3 class="h6 fw-bold">{translate key=ScheduleRules}</h3>
                            <dl class="row small mb-0">
                                <dt class="col-sm-4 text-body-secondary">{translate key=Availability}</dt>
                                <dd class="col-sm-8">
                                    {if $schedule->HasAvailability()}
                                        {formatdate date=$schedule->GetAvailabilityBegin() timezone=$Timezone key=schedule_daily}
                                        – {formatdate date=$schedule->GetAvailabilityEnd() timezone=$Timezone key=schedule_daily}
                                    {else}
                                        {translate key=AvailableAllYear}
                                    {/if}
                                </dd>
                                <dt class="col-sm-4 text-body-secondary">{translate key=Reservations}</dt>
                                <dd class="col-sm-8">
                                    {if $schedule->EnforceConcurrentReservationMaximum()}
                                        {translate key=ScheduleConcurrentMaximum args=[$schedule->GetTotalConcurrentReservations()]}
                                    {else}
                                        {translate key=ScheduleConcurrentMaximumNone}
                                    {/if}
                                    <br>
                                    {if $schedule->EnforceMaxResourcesPerReservation()}
                                        {translate key=ScheduleResourcesPerReservationMaximum args=[$schedule->GetMaxResourcesPerReservation()]}
                                    {else}
                                        {translate key=ScheduleResourcesPerReservationNone}
                                    {/if}
                                </dd>
                                <dt class="col-sm-4 text-body-secondary">{translate key=DefaultStyle}</dt>
                                <dd class="col-sm-8">{if isset($StyleNames[$schedule->GetDefaultStyle()->value])}{$StyleNames[$schedule->GetDefaultStyle()->value]}{/if}</dd>
                                {if !empty($CreditsEnabled)}
                                    <dt class="col-sm-4 text-body-secondary">{translate key=PeakTimes}</dt>
                                    <dd class="col-sm-8 check-peak-times">{call name=check_peak_times layout=$layout DayNames=$DayNames Months=$Months|default:[]}</dd>
                                {/if}
                                <dt class="col-sm-4 text-body-secondary">{translate key=ScheduleAdministrator}</dt>
                                <dd class="col-sm-8">{if $schedule->GetAdminGroupId() !== null && isset($AdminGroups[$schedule->GetAdminGroupId()])}{$AdminGroups[$schedule->GetAdminGroupId()]->Name|escape:'html':'UTF-8':false}{else}{translate key=None}{/if}</dd>
                                <dt class="col-sm-4 text-body-secondary">{translate key=Resources}</dt>
                                <dd class="col-sm-8 check-schedule-resources">
                                    {foreach $Tree[$scheduleId].resources|default:[] as $resource}
                                        <a class="link-primary" href="#resource-{$resource->GetResourceId()}">{$resource->GetName()|escape:'html':'UTF-8':false}</a>{if !$resource@last}, {/if}
                                    {foreachelse}
                                        {translate key=None}
                                    {/foreach}
                                </dd>
                                {if $schedule->GetIsCalendarSubscriptionAllowed()}
                                    <dt class="col-sm-4 text-body-secondary">{translate key=PublicId}</dt>
                                    <dd class="col-sm-8">{$schedule->GetPublicId()|escape:'html':'UTF-8':false}</dd>
                                {/if}
                            </dl>
                        </div>
                        <div class="col-12 col-xl-6">
                            <h3 class="h6 fw-bold">{translate key=ScheduleLayout args=[$schedule->GetTimezone()|escape]}</h3>
                            {if $layout->UsesCustomLayout()}
                                <p>{translate key=ThisScheduleUsesACustomLayout}</p>
                                {call name=check_day_list rows=$Timelines[$scheduleId] DayNames=$DayNames}
                            {elseif $layout->UsesDailyLayouts()}
                                <p>{translate key=LayoutVariesByDay}</p>
                                {call name=check_day_list rows=$Timelines[$scheduleId] DayNames=$DayNames}
                            {else}
                                <dl class="row small mb-0">
                                    <dt class="col-sm-4 text-body-secondary">{translate key=ReservableTimeSlots}</dt>
                                    <dd class="col-sm-8">{call name=check_periods layout=$layout day=null reservable=true}</dd>
                                    <dt class="col-sm-4 text-body-secondary">{translate key=BlockedTimeSlots}</dt>
                                    <dd class="col-sm-8">{call name=check_periods layout=$layout day=null reservable=false}</dd>
                                </dl>
                            {/if}
                        </div>
                    </div>
                    <div class="mt-3">
                        <a class="btn btn-outline-primary btn-sm"
                            href="{$Path}{Pages::SCHEDULE}?{QueryStringKeys::SCHEDULE_ID}={$scheduleId}">{translate key=ViewSchedule}</a>
                    </div>
                </section>
            {/foreach}

            <section id="check-results" class="card card-body shadow" aria-labelledby="check-results-title">
                <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
                    <div>
                        <h2 class="h5 mb-0" id="check-results-title">{translate key=AllResources}</h2>
                        <p id="check-results-count" class="text-body-secondary small mb-0" role="status">{translate key=ResourceCountX args=[$Resources|count]}</p>
                    </div>
                    <div>
                        <label for="check-sort" class="form-label fw-bold mb-1">{translate key=SortBy}</label>
                        <select id="check-sort" class="form-select form-select-sm">
                            <option value="name">{translate key=Name}</option>
                            <option value="capacity">{translate key=Capacity}</option>
                            <option value="location">{translate key=Location}</option>
                            <option value="type">{translate key=ResourceType}</option>
                            <option value="next">{translate key=NextReservableSlot}</option>
                        </select>
                    </div>
                </div>

                {if !empty($Resources)}
                    <div class="table-responsive">
                        <table class="check-table table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{translate key=Resource}</th>
                                    <th scope="col">{translate key=ResourceType}</th>
                                    <th scope="col" class="check-col-schedule">{translate key=Schedule}</th>
                                    <th scope="col">{translate key=Location}</th>
                                    <th scope="col">{translate key=Capacity}</th>
                                    <th scope="col">{translate key=Conditions}</th>
                                    <th scope="col">{translate key=NextReservableSlot}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {foreach $Resources as $resource}
                                    {$resourceId = $resource->GetId()}
                                    {if $resource->HasResourceType() && isset($ResourceTypes[$resource->GetResourceTypeId()])}{$typeName = $ResourceTypes[$resource->GetResourceTypeId()]->Name()}{else}{$typeName = ''}{/if}
                                    <tr data-resource-id="{$resourceId}"
                                        data-schedule-id="{$resource->GetScheduleId()}"
                                        data-type-id="{if $resource->HasResourceType()}{$resource->GetResourceTypeId()}{else}0{/if}"
                                        data-groups="{$resource->GetResourceGroupIds()|join:' '}"
                                        data-capacity="{if $resource->HasMaxParticipants()}{$resource->GetMaxParticipants()}{/if}"
                                        data-approval="{if $resource->GetRequiresApproval()}1{else}0{/if}"
                                        data-name="{$resource->GetName()|escape:'html':'UTF-8':false}"
                                        data-location="{$resource->GetLocation()|escape:'html':'UTF-8':false}"
                                        data-type-name="{$typeName|escape:'html':'UTF-8':false}"
                                        data-next="{if isset($Occupancy[$resourceId].next.utc)}{$Occupancy[$resourceId].next.utc}{/if}"
                                        data-search="{if isset($SearchTexts[$resourceId])}{$SearchTexts[$resourceId]|escape}{/if}"
                                        {if isset($ResourceAttributes[$resourceId])}{foreach $ResourceAttributes[$resourceId] as $item}
                                            data-attribute-{$item.attribute->Id()}="{$item.value|escape:'html':'UTF-8':false}"
                                        {/foreach}{/if}>
                                        <td>
                                            <a class="link-primary d-inline-flex align-items-center gap-2 py-2 fw-semibold text-decoration-none" href="#resource-{$resourceId}">
                                                {call name=check_status resource=$resource StatusReasons=$StatusReasons textHidden=true}
                                                {if $resource->HasColor()}
                                                    {call name=check_color resource=$resource}
                                                {/if}
                                                <span>{$resource->GetName()|escape:'html':'UTF-8':false}</span>
                                            </a>
                                        </td>
                                        <td>{if $typeName}{$typeName|escape:'html':'UTF-8':false}{else}{translate key=NoResourceTypeLabel}{/if}</td>
                                        <td class="check-col-schedule">{if isset($Schedules[$resource->GetScheduleId()])}{$Schedules[$resource->GetScheduleId()]->GetName()|escape:'html':'UTF-8':false}{/if}</td>
                                        <td>{$resource->GetLocation()|escape:'html':'UTF-8':false}</td>
                                        <td>{if $resource->HasMaxParticipants()}{$resource->GetMaxParticipants()}{/if}</td>
                                        <td>
                                            {if $resource->GetRequiresApproval()}
                                                <span class="badge text-bg-warning">{translate key=RequiresApproval}</span>
                                            {/if}
                                            {if $resource->GetAllowMultiday()}
                                                <span class="badge text-bg-light">{translate key=MultipleDays}</span>
                                            {/if}
                                        </td>
                                        <td class="align-middle">
                                            {if isset($Occupancy[$resourceId])}
                                                <div class="check-next small">{call name=check_next_slot occupancy=$Occupancy[$resourceId] resource=$resource DayNames=$DayNames Path=$Path}</div>
                                            {/if}
                                        </td>
                                    </tr>
                                {/foreach}
                            </tbody>
                        </table>
                    </div>
                    <div id="check-pagination" class="mt-3 small" hidden>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <span id="check-range"></span>
                            <ul class="pagination pagination-sm align-items-center mb-0">
                                <li class="page-item">
                                    <button type="button" class="page-link" data-action="previous-page"
                                        aria-label="{translate key=PreviousPage}"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
                                </li>
                                <li class="page-item disabled"><span class="page-link" id="check-page"></span></li>
                                <li class="page-item">
                                    <button type="button" class="page-link" data-action="next-page"
                                        aria-label="{translate key=NextPage}"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
                                </li>
                            </ul>
                        </div>
                    </div>
                {/if}

                <div id="check-empty" class="py-4" hidden>
                    <div class="d-flex flex-column align-items-start gap-2">
                        <strong>{translate key=NoResourcesMatch}</strong>
                        <button type="button" class="btn btn-outline-primary btn-sm" data-action="clear-filters">{translate key=ClearAllFilters}</button>
                    </div>
                </div>
            </section>

            {foreach $Resources as $resource}
                {$resourceId = $resource->GetId()}
                {$scheduleId = $resource->GetScheduleId()}
                {if isset($Schedules[$scheduleId])}{$schedule = $Schedules[$scheduleId]}{else}{$schedule = null}{/if}
                {if $resource->HasResourceType()}{$typeId = $resource->GetResourceTypeId()}{else}{$typeId = 0}{/if}
                <article class="check-panel card card-body shadow" id="resource-{$resourceId}"
                    data-resource-id="{$resourceId}" aria-labelledby="resource-{$resourceId}-name">
                    <div class="row g-3">
                        {if $resource->HasImage()}
                            <div class="col-12 col-md-4">
                                {call name=check_images resource=$resource}
                            </div>
                        {/if}
                        <div class="col">
                            {if $schedule}
                                <nav aria-label="{translate key=Schedule}">
                                    <ol class="breadcrumb small mb-1">
                                        <li class="breadcrumb-item"><a class="link-primary" href="#schedule-{$scheduleId}">{$schedule->GetName()|escape:'html':'UTF-8':false}</a></li>
                                        {if isset($ResourceTypes[$typeId])}
                                            <li class="breadcrumb-item"><a class="link-primary" href="#schedule-{$scheduleId}-type-{$typeId}">{$ResourceTypes[$typeId]->Name()|escape:'html':'UTF-8':false}</a></li>
                                        {/if}
                                    </ol>
                                </nav>
                            {/if}
                            <h2 class="h4" id="resource-{$resourceId}-name">{$resource->GetName()|escape:'html':'UTF-8':false}</h2>
                            <div class="check-badges d-flex flex-wrap align-items-center gap-2 mb-3">
                                {call name=check_status resource=$resource StatusReasons=$StatusReasons}
                                {if $resource->GetRequiresApproval()}
                                    <span class="badge text-bg-warning">{translate key=RequiresApproval}</span>
                                {/if}
                            </div>
                            <dl class="check-details row small mb-0">
                                <dt class="col-sm-4 text-body-secondary">{translate key=ResourceId}</dt>
                                <dd class="col-sm-8">{$resourceId}</dd>
                                <dt class="col-sm-4 text-body-secondary">{translate key=Description}</dt>
                                <dd class="col-sm-8">{if $resource->HasDescription()}{$resource->GetDescription()|sanitize_rich_text}{else}{translate key=NoDescriptionLabel}{/if}</dd>
                                <dt class="col-sm-4 text-body-secondary">{translate key=Location}</dt>
                                <dd class="col-sm-8">{if $resource->HasLocation()}{$resource->GetLocation()|escape:'html':'UTF-8':false}{else}{translate key=NoLocationLabel}{/if}</dd>
                                <dt class="col-sm-4 text-body-secondary">{translate key=Contact}</dt>
                                <dd class="col-sm-8">{if $resource->HasContact()}{$resource->GetContact()|escape:'html':'UTF-8':false}{else}{translate key=NoContactLabel}{/if}</dd>
                                <dt class="col-sm-4 text-body-secondary">{translate key=ResourceAdministrator}</dt>
                                <dd class="col-sm-8">{if $resource->GetAdminGroupId() !== null && isset($AdminGroups[$resource->GetAdminGroupId()])}{$AdminGroups[$resource->GetAdminGroupId()]->Name|escape:'html':'UTF-8':false}{else}{translate key=None}{/if}</dd>
                                <dt class="col-sm-4 text-body-secondary">{translate key=ResourceColor}</dt>
                                <dd class="col-sm-8">
                                    {if $resource->HasColor()}
                                        <span class="d-inline-flex align-items-center gap-2">{call name=check_color resource=$resource}{$resource->GetColor()|escape:'html':'UTF-8':false}</span>
                                    {else}
                                        {translate key=None}
                                    {/if}
                                </dd>
                                <dt class="col-sm-4 text-body-secondary">{translate key=ResourceGroups}</dt>
                                <dd class="col-sm-8">
                                    {$groupNames = []}
                                    {foreach $resource->GetResourceGroupIds() as $groupId}{if isset($ResourceGroups[$groupId])}{$groupNames[] = $ResourceGroups[$groupId]->name}{/if}{/foreach}
                                    {if empty($groupNames)}{translate key=None}{else}{$groupNames|join:', '|escape:'html':'UTF-8':false}{/if}

                                </dd>
                                <dt class="col-sm-4 text-body-secondary">{translate key=Notes}</dt>
                                <dd class="col-sm-8">{if $resource->HasNotes()}{$resource->GetNotes()|sanitize_rich_text}{else}{translate key=NoNotesLabel}{/if}</dd>
                                <dt class="col-sm-4 text-body-secondary">{translate key=Public}</dt>
                                <dd class="col-sm-8">
                                    {if $resource->GetIsCalendarSubscriptionAllowed()}
                                        {capture assign=displayUrl}{$ScriptUrl}/{Pages::DISPLAY_RESOURCE}?{QueryStringKeys::RESOURCE_ID}={$resource->GetPublicId()}{/capture}
                                        <a class="link-primary text-break" href="{$displayUrl|escape}">{$displayUrl|escape}</a>
                                        <br>{translate key=PublicId}: <span class="fw-bold">{$resource->GetPublicId()|escape}</span>
                                    {else}
                                        {translate key=None}
                                    {/if}
                                </dd>
                            </dl>
                        </div>
                    </div>

                    <h3 class="h6 fw-bold mt-4">{translate key=ReservationRules}</h3>
                    <div class="check-rules row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 small">
                        <div class="col">
                            <h4 class="h6 small fw-bold text-body-secondary mb-1">{translate key=Duration}</h4>
                            <ul class="list-unstyled mb-0">
                                <li>{if $resource->HasMinLength()}{translate key=ResourceMinLength args=[$resource->GetMinLength()]}{else}{translate key=ResourceMinLengthNone}{/if}</li>
                                <li>{if $resource->HasMaxLength()}{translate key=ResourceMaxLength args=[$resource->GetMaxLength()]}{else}{translate key=ResourceMaxLengthNone}{/if}</li>
                                <li>{if $resource->HasBufferTime()}{translate key=ResourceBufferTime args=[$resource->GetBufferTime()]}{else}{translate key=ResourceBufferTimeNone}{/if}</li>
                                <li>{if $resource->GetAllowMultiday()}{translate key=ResourceAllowMultiDay}{else}{translate key=ResourceNotAllowMultiDay}{/if}</li>
                            </ul>
                        </div>
                        {if !empty($CreditsEnabled)}
                            <div class="col">
                                <h4 class="h6 small fw-bold text-body-secondary mb-1">{translate key=Credits}</h4>
                                <ul class="list-unstyled mb-0">
                                    <li>{translate key=CreditUsagePerSlot args=[$resource->GetCreditsPerSlot()]}</li>
                                    <li>{translate key=PeakCreditUsagePerSlot args=[$resource->GetPeakCreditsPerSlot()]}</li>
                                </ul>
                            </div>
                        {/if}
                        <div class="col">
                            <h4 class="h6 small fw-bold text-body-secondary mb-1">{translate key=Capacity}</h4>
                            <ul class="list-unstyled mb-0">
                                <li>{if $resource->HasMaxParticipants()}{translate key=ResourceCapacity args=[$resource->GetMaxParticipants()]}{else}{translate key=ResourceCapacityNone}{/if}</li>
                            </ul>
                        </div>
                        <div class="col">
                            <h4 class="h6 small fw-bold text-body-secondary mb-1">{translate key=Access}</h4>
                            <ul class="list-unstyled mb-0">
                                <li>{if $resource->HasMinNoticeAdd()}{translate key=ResourceMinNotice args=[$resource->GetMinNoticeAdd()]}{else}{translate key=ResourceMinNoticeNone}{/if}</li>
                                <li>{if $resource->HasMinNoticeUpdate()}{translate key=ResourceMinNoticeUpdate args=[$resource->GetMinNoticeUpdate()]}{else}{translate key=ResourceMinNoticeNoneUpdate}{/if}</li>
                                <li>{if $resource->HasMinNoticeDelete()}{translate key=ResourceMinNoticeDelete args=[$resource->GetMinNoticeDelete()]}{else}{translate key=ResourceMinNoticeNoneDelete}{/if}</li>
                                <li>{if $resource->HasMaxNotice()}{translate key=ResourceMaxNotice args=[$resource->GetMaxNotice()]}{else}{translate key=ResourceMaxNoticeNone}{/if}</li>
                                <li>{if $resource->GetRequiresApproval()}{translate key=ResourceRequiresApproval}{else}{translate key=ResourceRequiresApprovalNone}{/if}</li>
                                <li>{if $resource->GetAutoAssign()}{translate key=ResourcePermissionAutoGranted}{else}{translate key=ResourcePermissionNotAutoGranted}{/if}</li>
                                <li>{if $resource->IsCheckInEnabled()}{translate key=RequiresCheckInNotification}{else}{translate key=NoCheckInRequiredNotification}{/if}</li>
                                {if $resource->IsAutoReleased()}
                                    <li>{translate key=AutoReleaseNotification args=[$resource->GetAutoReleaseMinutes()]}</li>
                                {/if}
                                <li>{if $resource->GetAllowConcurrentReservations()}{translate key=ResourceConcurrentReservations args=[$resource->GetMaxConcurrentReservations()]}{else}{translate key=ResourceConcurrentReservationsNone}{/if}</li>
                            </ul>
                        </div>
                    </div>

                    <div class="row g-4 mt-0">
                        {if $schedule}
                            <div class="col-12">
                                <h3 class="h6 fw-bold">{translate key=NextReservableSlot}</h3>
                                {if isset($Occupancy[$resourceId])}
                                    {$occupancy = $Occupancy[$resourceId]}
                                    <p class="check-next fw-semibold mb-1">{call name=check_next_slot occupancy=$occupancy resource=$resource DayNames=$DayNames Path=$Path}</p>
                                    <p class="small text-body-secondary mb-3">{translate key=NextReservableSlotNote}</p>
                                    <div class="check-today mb-3">
                                        <p class="small fw-bold mb-1">{translate key=TodaysOccupancy}</p>
                                        {call name=check_busy busy=$occupancy.busy}
                                    </div>
                                {/if}
                                <a class="check-back btn btn-outline-secondary btn-sm" href="#schedule-{$scheduleId}"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>{translate key=BackToX args=[$schedule->GetName()|escape:'html':'UTF-8':false]}</a>
                            </div>
                        {/if}
                        {if !empty($ResourceAttributes[$resourceId])}
                            <div class="col-12 col-xl-6">
                                <h3 class="h6 fw-bold">{translate key=CustomAttributes}</h3>
                                <dl class="check-attributes row small mb-0">
                                    {foreach $ResourceAttributes[$resourceId] as $item}
                                        <dt class="col-sm-4 text-body-secondary">{$item.attribute->Label()|escape:'html':'UTF-8':false}</dt>
                                        <dd class="col-sm-8">{if $item.display !== null}{$item.display|escape:'html':'UTF-8':false}{else}{translate key=NoValueSet}{/if}</dd>
                                    {/foreach}
                                </dl>
                            </div>
                        {/if}
                    </div>
                </article>
            {/foreach}
        </div>
    </div>
</div>
