<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Pages/CheckPage.php');

class CheckContentTemplateTest extends TestBase
{
    private const SCRIPT_URL = 'https://booking.example.test/Web';
    private const SCHEDULE_ID = 1;

    private const TYPE_ID = 7;

    private const TEXT_ATTRIBUTE = 20;

    private const CHECKBOX_ATTRIBUTE = 21;

    public function testListsEveryResourceWithTheDataThatTheFiltersRead(): void
    {
        $xpath = $this->renderPage();

        $rows = $xpath->query(expression: '//table[contains(@class, "check-table")]/tbody/tr');
        $this->assertNotFalse($rows);
        $this->assertCount(2, $rows);

        $room = $xpath->query(expression: '//tr[@data-resource-id="1"]')->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $room);
        $this->assertSame((string) self::SCHEDULE_ID, $room->getAttribute('data-schedule-id'));
        $this->assertSame((string) self::TYPE_ID, $room->getAttribute('data-type-id'));
        $this->assertSame('12', $room->getAttribute('data-capacity'));
        $this->assertSame('1', $room->getAttribute('data-approval'));
        $this->assertSame('3', $room->getAttribute('data-attribute-' . self::TEXT_ATTRIBUTE));
        $this->assertSame('<b>Room</b> A Building A Quiet room & more', $room->getAttribute('data-search'));
        $link = $xpath->query(expression: './/a', contextNode: $room)->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $link);
        $this->assertSame('#resource-1', $link->getAttribute('href'));

        $untyped = $xpath->query(expression: '//tr[@data-resource-id="2"]')->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $untyped);
        $this->assertSame('0', $untyped->getAttribute('data-type-id'));
        $this->assertSame('', $untyped->getAttribute('data-capacity'));
    }

    public function testEscapesNamesAndSanitizesDescriptions(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('&lt;b&gt;Room&lt;/b&gt; A', $html);
        $this->assertStringNotContainsString('<b>Room</b>', $html);
        $this->assertStringContainsString('<em>Quiet</em>', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function testHasAPanelForEachScheduleAndResource(): void
    {
        $xpath = $this->renderPage();

        $this->assertCount(1, $xpath->query(expression: '//section[@id="schedule-1"]'));
        $this->assertCount(1, $xpath->query(expression: '//article[@id="resource-1"]'));
        $this->assertCount(1, $xpath->query(expression: '//article[@id="resource-2"]'));
    }

    public function testTreeListsTheResourcesOfEachScheduleWithoutTheirTypes(): void
    {
        $xpath = $this->renderPage();

        $links = array_map(
            callback: fn (DOMNode $link) => $link instanceof DOMElement ? [$link->getAttribute('href'), trim($link->textContent)] : [],
            array: iterator_to_array($xpath->query(expression: '//div[@id="check-tree-resources-' . self::SCHEDULE_ID . '"]/a'))
        );
        $this->assertCount(2, $links);
        $this->assertSame('#resource-1', $links[0][0]);
        $this->assertStringEndsWith('<b>Room</b> A', $links[0][1]);
        $this->assertSame('#resource-2', $links[1][0]);
        $this->assertCount(0, $xpath->query(expression: '//nav[contains(@class, "check-tree")]//a[contains(@href, "-type-")]'));
    }

    public function testBreadcrumbShowsTheTypeOnlyOfAResourceThatHasOne(): void
    {
        $xpath = $this->renderPage();

        $this->assertCount(1, $xpath->query(expression: '//article[@id="resource-1"]//ol[contains(@class, "breadcrumb")]/li[a[@href="#schedule-1-type-' . self::TYPE_ID . '"]]'));
        $this->assertCount(1, $xpath->query(expression: '//article[@id="resource-2"]//ol[contains(@class, "breadcrumb")]/li'));
    }

    public function testAttributeFiltersMatchTheTypeOfTheAttribute(): void
    {
        $xpath = $this->renderPage();

        $text = $xpath->query(expression: '//input[@data-attribute-id="' . self::TEXT_ATTRIBUTE . '"]')->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $text);
        $this->assertSame('contains', $text->getAttribute('data-match'));

        $checkbox = $xpath->query(expression: '//select[@data-attribute-id="' . self::CHECKBOX_ATTRIBUTE . '"]')->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $checkbox);
        $this->assertSame('exact', $checkbox->getAttribute('data-match'));
    }

    public function testShowsTheAttributesOfAResource(): void
    {
        $xpath = $this->renderPage();

        $panel = '//article[@id="resource-1"]';
        $terms = $xpath->query(expression: $panel . '//dl[contains(@class, "check-attributes")]/dt');
        $this->assertNotFalse($terms);
        $labels = array_map(callback: fn (DOMNode $node) => trim($node->textContent), array: iterator_to_array($terms));
        $this->assertContains('Floor', $labels);
    }

    public function testHasNoFilterForReservationsAcrossDays(): void
    {
        $xpath = $this->renderPage();

        $this->assertCount(0, $xpath->query(expression: '//*[@data-filter="multiday"]'));
        $this->assertCount(0, $xpath->query(expression: '//tr[@data-multiday]'));
    }

    public function testShowsNoPermissionOfTheUser(): void
    {
        $html = $this->render();

        $this->assertStringNotContainsString('FullAccess', $html);
        $this->assertStringNotContainsString('ViewOnly', $html);
    }

    public function testTitleHasNoLegendOfTheStatuses(): void
    {
        $xpath = $this->renderPage();

        $this->assertCount(1, $xpath->query(expression: '//h1'));
        $this->assertCount(0, $xpath->query(expression: '//h1/following-sibling::*'));
    }

    public function testSaysSoWhenThereIsNoResource(): void
    {
        $html = $this->render(withResources: false);

        $this->assertStringContainsString('NoResourcesToView', $html);
        $this->assertStringNotContainsString('check-table', $html);
    }

    /**
     * Resources::GetString() formats a text with %s placeholders even when
     * it is given no value, so the template has to give the placeholders.
     */
    #[PHPUnit\Framework\Attributes\DataProvider('languages')]
    public function testKeepsThePlaceholdersOfTheTextsForTheScript(string $language): void
    {
        Resources::SetInstance(null);
        Resources::GetInstance()->SetLanguage($language);

        $root = $this->renderPage()->query(expression: '//div[@id="page-check"]')->item(index: 0);

        $this->assertInstanceOf(DOMElement::class, $root);
        $this->assertSame(3, substr_count(haystack: $root->getAttribute('data-text-showing'), needle: '%s'));
        $this->assertSame(2, substr_count(haystack: $root->getAttribute('data-text-page'), needle: '%s'));
        $this->assertSame(1, substr_count(haystack: $root->getAttribute('data-text-count'), needle: '%s'));
        $this->assertSame(1, substr_count(haystack: $root->getAttribute('data-text-remove-filter'), needle: '%s'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function languages(): array
    {
        return ['English' => ['en_us'], 'Spanish' => ['es'], 'French' => ['fr_fr'], 'German' => ['de_de']];
    }

    public function testShowsEveryImageOfAResourceInACarousel(): void
    {
        $xpath = $this->renderPage();

        $images = $xpath->query(expression: '//article[@id="resource-1"]//div[contains(@class, "carousel-item")]/div/img');
        $this->assertNotFalse($images);
        $sources = array_map(
            callback: fn (DOMNode $image) => $image instanceof DOMElement ? basename($image->getAttribute('src')) : '',
            array: iterator_to_array($images)
        );
        $this->assertSame(['room-front.jpg', 'room-side.jpg', 'room-back.jpg'], $sources);
        $this->assertCount(3, $xpath->query(expression: '//div[@id="check-images-1"]//button[@data-bs-slide-to]'));
    }

    public function testResourcePanelListsTheReservationsAndBlackoutsOfToday(): void
    {
        $xpath = $this->renderPage();

        $busy = $xpath->query(expression: '//article[@id="resource-1"]//div[contains(@class, "check-today")]//li[not(contains(@class, "list-inline-item"))]');
        $this->assertNotFalse($busy);
        $this->assertSame(['09:00 – 10:00 · Reserved', '10:00 – 11:00 · BlackoutTime'], array_map(
            callback: fn (DOMNode $item) => trim($item->textContent),
            array: iterator_to_array($busy)
        ));
        $this->assertStringContainsString(
            'NothingBookedToday',
            (string) $xpath->evaluate(expression: 'string(//article[@id="resource-2"]//div[contains(@class, "check-today")])')
        );
    }

    public function testShowsNoBars(): void
    {
        $xpath = $this->renderPage(dailyLayout: true);

        $this->assertCount(0, $xpath->query(expression: '//div[contains(@class, "progress-stacked")]'));
        $this->assertSame('NextReservableSlot', $this->text(xpath: $xpath, expression: '//table//th[last()]'));
    }

    public function testShowsTheDateAndTheTimesOfTheNextReservableSlot(): void
    {
        $xpath = $this->renderPage();

        $this->assertMatchesRegularExpression(
            '#^Friday 01/01/\d+ · 14:00 – 16:00$#',
            $this->visibleText(xpath: $xpath, expression: '//tr[@data-resource-id="1"]//div[contains(@class, "check-next")]')
        );
        $this->assertMatchesRegularExpression(
            '#^Friday 01/01/\d+ · 14:00 – 16:00$#',
            $this->visibleText(xpath: $xpath, expression: '//article[@id="resource-1"]//p[contains(@class, "check-next")]')
        );
        $column = $xpath->query(expression: '//article[@id="resource-1"]//p[contains(@class, "check-next")]/..')->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $column);
        $this->assertSame('col-12', $column->getAttribute('class'));
        $this->assertStringContainsString(
            'NextReservableSlotNote',
            $this->text(xpath: $xpath, expression: '//article[@id="resource-1"]//p[contains(@class, "check-next")]/following-sibling::p[1]')
        );
    }

    public function testNextReservableSlotLinksToTheScheduleOnItsDateShowingTheResource(): void
    {
        $xpath = $this->renderPage();

        $expected = 'schedule.php?sid=' . self::SCHEDULE_ID . '&rid=1&sd=2027-01-01';
        foreach (['//tr[@data-resource-id="1"]//div[contains(@class, "check-next")]', '//article[@id="resource-1"]//p[contains(@class, "check-next")]'] as $slot) {
            $link = $xpath->query(expression: $slot . '/a')->item(index: 0);
            $this->assertInstanceOf(DOMElement::class, $link);
            $this->assertSame($expected, $link->getAttribute('href'));
            $this->assertStringStartsWith('Friday', $link->textContent);
            // it says where it goes, to the eye and to a screen reader
            $this->assertSame('ViewSchedule', $link->getAttribute('title'));
            $this->assertCount(1, $xpath->query(expression: './/i[contains(@class, "bi-calendar-week")]', contextNode: $link));
            $this->assertSame('· ViewSchedule', trim($xpath->evaluate(expression: 'string(.//span[contains(@class, "visually-hidden")])', contextNode: $link)));
        }
        $this->assertCount(0, $xpath->query(expression: '//article[@id="resource-2"]//p[contains(@class, "check-next")]/a'));
    }

    public function testResourcePanelLeadsBackToItsSchedule(): void
    {
        $xpath = $this->renderPage();

        $back = $xpath->query(expression: '//article[@id="resource-1"]//a[contains(@class, "check-back")]')->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $back);
        $this->assertSame('#schedule-' . self::SCHEDULE_ID, $back->getAttribute('href'));
        $this->assertStringContainsString('Main', $back->textContent);
        $this->assertCount(1, $xpath->query(expression: './/i[contains(@class, "bi-arrow-left")]', contextNode: $back));
    }

    public function testSaysTomorrowForANextReservableSlotOfTomorrow(): void
    {
        $xpath = $this->renderPage(nextSlot: 'tomorrow');

        $this->assertSame(
            'Tomorrow · 14:00 – 16:00',
            $this->visibleText(xpath: $xpath, expression: '//article[@id="resource-1"]//p[contains(@class, "check-next")]')
        );
    }

    public function testTableCanBeSortedByTheNextReservableSlot(): void
    {
        $xpath = $this->renderPage();

        $this->assertCount(1, $xpath->query(expression: '//select[@id="check-sort"]/option[@value="next"]'));
        $this->assertSame('2027-01-01 20:00', $this->text(xpath: $xpath, expression: '//tr[@data-resource-id="1"]/@data-next'));
        $this->assertSame('', $this->text(xpath: $xpath, expression: '//tr[@data-resource-id="2"]/@data-next'));
    }

    public function testSaysTodayForANextReservableSlotOfToday(): void
    {
        $xpath = $this->renderPage(nextSlot: 'today');

        $this->assertSame(
            'Today · 14:00 – 16:00',
            $this->visibleText(xpath: $xpath, expression: '//article[@id="resource-1"]//p[contains(@class, "check-next")]')
        );
    }

    public function testSaysUntilWhenTheNextReservableSlotWasLookedFor(): void
    {
        $xpath = $this->renderPage(nextSlot: 'none');

        $this->assertMatchesRegularExpression(
            '#^NoReservableSlotUntil01/29/\d+$#',
            $this->visibleText(xpath: $xpath, expression: '//article[@id="resource-1"]//p[contains(@class, "check-next")]')
        );
    }

    public function testUnavailableResourceHasNoNextReservableSlot(): void
    {
        $xpath = $this->renderPage();

        $this->assertSame(
            'Unavailable',
            $this->text(xpath: $xpath, expression: '//tr[@data-resource-id="2"]//div[contains(@class, "check-next")]')
        );
        $this->assertSame('Unavailable', $this->text(xpath: $xpath, expression: '//article[@id="resource-2"]//p[contains(@class, "check-next")]'));
    }

    public function testSchedulePanelShowsItsRulesOnTheLeftAndItsLayoutOnTheRight(): void
    {
        $xpath = $this->renderPage();

        $headings = $xpath->query(expression: '//section[@id="schedule-1"]//h3');
        $this->assertNotFalse($headings);
        $this->assertCount(2, $headings);
        $this->assertSame('ScheduleRules', trim((string) $headings->item(index: 0)?->textContent));
        $this->assertStringStartsWith('ScheduleLayout', trim((string) $headings->item(index: 1)?->textContent));
        foreach ($headings as $heading) {
            $column = $heading->parentNode;
            $this->assertInstanceOf(DOMElement::class, $column);
            $this->assertSame('col-12 col-xl-6', $column->getAttribute('class'));
        }
    }

    public function testSchedulePanelListsTheDaysByNameWithTheirReservablePeriodsWithoutBars(): void
    {
        $xpath = $this->renderPage(dailyLayout: true);

        $section = '//section[@id="schedule-1"]';
        $this->assertCount(0, $xpath->query(expression: $section . '//div[contains(@class, "check-day-bar")]'));
        $this->assertSame(
            ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            array_map(
                callback: fn (DOMNode $day) => trim($day->textContent),
                array: iterator_to_array($xpath->query(expression: $section . '//dl[contains(@class, "check-days")]/dt'))
            )
        );
        $this->assertSame(
            'Thursday',
            trim((string) $xpath->evaluate(expression: 'string(' . $section . '//dl[contains(@class, "check-days")]/dt[contains(@class, "fw-bold")])'))
        );
        $this->assertSame(
            '06:00 – 24:00',
            trim((string) $xpath->evaluate(expression: 'string(' . $section . '//dl[contains(@class, "check-days")]/dd[1])'))
        );
    }

    public function testShowsASingleImageWithoutACarousel(): void
    {
        $xpath = $this->renderPage();

        $this->assertCount(0, $xpath->query(expression: '//article[@id="resource-2"]//div[contains(@class, "carousel")]'));
        $this->assertCount(1, $xpath->query(expression: '//article[@id="resource-2"]//img'));
    }

    public function testFitsEveryImageWholeInAFrameOfTheSameSizeAndLoadsItLate(): void
    {
        $xpath = $this->renderPage();

        $images = $xpath->query(expression: '//article//img');
        $this->assertNotFalse($images);
        $this->assertCount(4, $images);
        foreach ($images as $image) {
            $this->assertInstanceOf(DOMElement::class, $image);
            $this->assertSame('lazy', $image->getAttribute('loading'));
            $this->assertStringContainsString('object-fit-contain', $image->getAttribute('class'));
            $frame = $image->parentNode;
            $this->assertInstanceOf(DOMElement::class, $frame);
            $this->assertStringContainsString('ratio ratio-4x3', $frame->getAttribute('class'));
        }
    }

    public function testShowsTheColourOfAResourceAsASwatch(): void
    {
        $xpath = $this->renderPage();

        $styles = array_map(
            callback: fn (DOMNode $attribute) => $attribute->nodeValue,
            array: iterator_to_array($xpath->query(expression: '//span[@aria-hidden="true"]/@style'))
        );
        $this->assertSame(['background-color: #336699', 'background-color: #336699'], $styles);
    }

    public function testShowsNoSwatchForAColourThatIsNotHex(): void
    {
        $xpath = $this->renderPage();

        $this->assertCount(0, $xpath->query(expression: '//*[contains(@style, "url(")]'));
        $this->assertCount(0, $xpath->query(expression: '//article[@id="resource-2"]//span[@aria-hidden="true"]'));
    }

    public function testShowsTheDetailsOfAResourceLikeTheResourcesPage(): void
    {
        $xpath = $this->renderPage();
        $room = '//article[@id="resource-1"]';
        $desk = '//article[@id="resource-2"]';

        $details = $xpath->query(expression: $room . '//dl[contains(@class, "check-details")]')->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $details);
        $this->assertStringContainsString('ResourceId', $details->textContent);
        $this->assertStringNotContainsString('SortOrder', $details->textContent);
        $this->assertStringContainsString('NoNotesLabel', $details->textContent);

        $link = $xpath->query(expression: $room . '//dl//a[contains(@href, "resource-display.php?rid=")]')->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $link);
        $this->assertStringStartsWith(self::SCRIPT_URL . '/resource-display.php?rid=', $link->getAttribute('href'));
        $this->assertCount(0, $xpath->query(expression: $desk . '//dl//a[contains(@href, "resource-display.php")]'));
    }

    public function testSchedulePanelLinksToTheResourcesOfTheSchedule(): void
    {
        $xpath = $this->renderPage();

        $links = array_map(
            callback: fn (DOMNode $link) => $link instanceof DOMElement ? $link->getAttribute('href') : '',
            array: iterator_to_array($xpath->query(expression: '//section[@id="schedule-' . self::SCHEDULE_ID . '"]//dd[contains(@class, "check-schedule-resources")]/a'))
        );
        $this->assertSame(['#resource-1', '#resource-2'], $links);
    }

    public function testSchedulePanelShowsThePeakTimesOnlyWhenCreditsAreEnabled(): void
    {
        $peak = '//section[@id="schedule-' . self::SCHEDULE_ID . '"]//dd[contains(@class, "check-peak-times")]';
        $this->assertCount(0, $this->renderPage()->query(expression: $peak));

        $times = $this->renderPage(creditsEnabled: true)->query(expression: $peak)->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $times);
        $this->assertStringContainsString('Between', $times->textContent);
        $this->assertStringContainsString('Monday, Friday', $times->textContent);
        $this->assertStringContainsString('March 1 – June 30', $times->textContent);
    }

    public function testGroupsTheReservationRulesLikeTheResourcesPage(): void
    {
        $xpath = $this->renderPage();
        $headings = array_map(
            callback: fn (DOMNode $heading) => trim($heading->textContent),
            array: iterator_to_array($xpath->query(expression: '//article[@id="resource-1"]//div[contains(@class, "check-rules")]//h4'))
        );

        $this->assertSame(['Duration', 'Capacity', 'Access'], $headings);
        $rules = $xpath->query(expression: '//article[@id="resource-1"]//div[contains(@class, "check-rules")]')->item(index: 0);
        $this->assertInstanceOf(DOMElement::class, $rules);
        $this->assertStringContainsString('ResourcePermissionAutoGranted', $rules->textContent);
        $this->assertStringNotContainsString('CreditUsagePerSlot', $rules->textContent);
    }

    public function testShowsTheCreditsOfAResourceWhenCreditsAreEnabled(): void
    {
        $xpath = $this->renderPage(creditsEnabled: true);
        $rules = $xpath->query(expression: '//article[@id="resource-1"]//div[contains(@class, "check-rules")]')->item(index: 0);

        $this->assertInstanceOf(DOMElement::class, $rules);
        $this->assertStringContainsString('Credits', $rules->textContent);
        $this->assertStringContainsString('CreditUsagePerSlot', $rules->textContent);
        $this->assertStringContainsString('PeakCreditUsagePerSlot', $rules->textContent);
    }

    private function text(DOMXPath $xpath, string $expression): string
    {
        return (string) preg_replace(pattern: '/\s+/', replacement: ' ', subject: trim((string) $xpath->evaluate(expression: 'string(' . $expression . ')')));
    }

    /**
     * The text an element shows, without the text only screen readers read.
     */
    private function visibleText(DOMXPath $xpath, string $expression): string
    {
        $text = '';
        foreach ($xpath->query(expression: $expression . '//text()[not(ancestor::*[contains(@class, "visually-hidden")])]') as $node) {
            $text .= $node->textContent;
        }

        return (string) preg_replace(pattern: '/\s+/', replacement: ' ', subject: trim($text));
    }

    /**
     * @param string $nextSlot later, today, tomorrow or none
     */
    private function renderPage(
        bool $dailyLayout = false,
        bool $todayShown = true,
        bool $creditsEnabled = false,
        string $nextSlot = 'later'
    ): DOMXPath {
        $document = new DOMDocument();
        $document->loadHTML(
            source: '<?xml encoding="UTF-8">' . $this->render(
                withResources: true,
                dailyLayout: $dailyLayout,
                todayShown: $todayShown,
                creditsEnabled: $creditsEnabled,
                nextSlot: $nextSlot
            ),
            options: LIBXML_NOERROR
        );

        return new DOMXPath(document: $document);
    }

    private function render(
        bool $withResources = true,
        bool $dailyLayout = false,
        bool $todayShown = true,
        bool $creditsEnabled = false,
        string $nextSlot = 'later'
    ): string {
        $schedule = new FakeSchedule(id: self::SCHEDULE_ID, name: 'Main', isDefault: true);
        $layout = new ScheduleLayout('UTC');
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
            ['start' => '06:00', 'end' => '24:00', 'label' => '', 'reservable' => true],
        ];
        $timeline = [];
        foreach ($dailyLayout ? DayOfWeek::Days() : [null] as $day) {
            $layout->AppendBlockedPeriod(startTime: new Time(hour: 0, minute: 0), endTime: new Time(hour: 6, minute: 0), label: null, dayOfWeek: $day);
            $layout->AppendPeriod(startTime: new Time(hour: 6, minute: 0), endTime: new Time(hour: 0, minute: 0), label: null, dayOfWeek: $day);
            $timeline[] = [
                'day' => $day,
                'today' => $todayShown && $day === DayOfWeek::THURSDAY,
                'segments' => $segments,
            ];
        }

        $room = BookableResource::CreateNew(resourceName: '<b>Room</b> A', scheduleId: self::SCHEDULE_ID);
        $room->SetMinNoticeAdd(TimeInterval::FromHours(2)->TotalSeconds());
        $room->SetBufferTime(TimeInterval::FromMinutes(15)->TotalSeconds());
        $room->SetResourceId(1);
        $room->ChangeStatus(ResourceStatus::AVAILABLE);
        $room->SetResourceTypeId(self::TYPE_ID);
        $room->SetMaxParticipants(12);
        $room->SetRequiresApproval(true);
        $room->SetLocation('Building A');
        $room->SetDescription('<em>Quiet</em> room<script>alert(1)</script>');
        $room->SetImage('room-front.jpg');
        $room->SetImages(['room-side.jpg', 'room-back.jpg']);
        $room->SetColor('#336699');
        $room->SetAutoAssign(true);
        $room->SetCreditsPerSlot(2);
        $room->EnableSubscription();
        $desk = BookableResource::CreateNew(resourceName: 'Desk', scheduleId: self::SCHEDULE_ID);
        $desk->SetResourceId(2);
        $desk->ChangeStatus(ResourceStatus::UNAVAILABLE);
        $desk->SetImage('desk.jpg');
        $desk->SetColor('red;background-image:url(x)');

        $textAttribute = new CustomAttribute(
            id: self::TEXT_ATTRIBUTE,
            label: 'Floor',
            type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
            category: CustomAttributeCategory::RESOURCE,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 1
        );
        $checkboxAttribute = new CustomAttribute(
            id: self::CHECKBOX_ATTRIBUTE,
            label: 'Accessible',
            type: CustomAttributeTypes::CHECKBOX,
            category: CustomAttributeCategory::RESOURCE,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 2
        );

        $resources = $withResources ? [1 => $room, 2 => $desk] : [];
        $vars = [
            'Resources' => $resources,
            'Schedules' => $withResources ? [self::SCHEDULE_ID => $schedule] : [],
            'Layouts' => [self::SCHEDULE_ID => $layout],
            'Timelines' => [self::SCHEDULE_ID => $timeline],
            'Occupancy' => [1 => [
                'busy' => [
                    ['start' => '09:00', 'end' => '10:00', 'kind' => CheckPresenter::RESERVED],
                    ['start' => '10:00', 'end' => '11:00', 'kind' => CheckPresenter::BLACKOUT],
                ],
                'next' => $nextSlot === 'none' ? null : [
                    'date' => Date::Parse(dateString: $nextSlot === 'today' ? '2026-12-31' : '2027-01-01', timezone: 'UTC'),
                    'today' => $nextSlot === 'today',
                    'tomorrow' => $nextSlot === 'tomorrow',
                    'start' => '14:00',
                    'end' => '16:00',
                    'label' => '',
                    'utc' => '2027-01-01 20:00',
                ],
                'nextUntil' => Date::Parse(dateString: '2027-01-29', timezone: 'UTC'),
            ], 2 => ['busy' => [], 'next' => null, 'nextUntil' => null]],
            'Tree' => $withResources ? [self::SCHEDULE_ID => [
                'schedule' => $schedule,
                'resources' => [$room, $desk],
            ]] : [],
            'ResourceTypes' => [self::TYPE_ID => new ResourceType(id: self::TYPE_ID, name: 'Room', description: '')],
            'ResourceGroups' => [],
            'AdminGroups' => [],
            'StatusReasons' => [],
            'AttributeFilters' => [$textAttribute, $checkboxAttribute],
            'ResourceAttributes' => [1 => [['attribute' => $textAttribute, 'value' => '3', 'display' => '3']], 2 => []],
            'Months' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
            'SearchTexts' => [1 => '<b>Room</b> A Building A Quiet room & more', 2 => 'Desk'],
            'DayNames' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            'StyleNames' => [ScheduleStyle::Standard->value => 'Standard'],
            'Timezone' => 'UTC',
            'Path' => '',
            'ScriptUrl' => self::SCRIPT_URL,
            'CreditsEnabled' => $creditsEnabled,
        ];

        return (new TwigRenderer())->render(templateName: 'Check/check-content.twig', vars: $vars);
    }
}
