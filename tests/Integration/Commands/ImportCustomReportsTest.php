<?php

namespace Piwik\Plugins\RebelMyReports\tests\Integration\Commands;

use Piwik\Common;
use Piwik\Db;
use Piwik\DbHelper;
use Piwik\Plugins\Goals\API as GoalsApi;
use Piwik\Plugins\RebelMyReports\GetReportData;
use Piwik\Plugins\RebelMyReports\Model;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\TestCase\ConsoleCommandTestCase;

/**
 * @group RebelMyReports
 * @group Plugins
 */
class ImportCustomReportsTest extends ConsoleCommandTestCase
{
    private const COMMAND = ['command' => 'rebelmyreports:import-customreports'];

    protected static function configureFixture($fixture)
    {
        parent::configureFixture($fixture);

        $fixture->createSuperUser = true;
    }

    public function setUp(): void
    {
        parent::setUp();

        Fixture::createWebsite('2024-01-01 00:00:00');
        Fixture::createWebsite('2024-01-01 00:00:00');
        (new Model())->install();
        // Tables made in a test are not reset between tests.
        Db::query('TRUNCATE ' . Common::prefixTable(Model::TABLE));
        Db::query('DROP TABLE IF EXISTS ' . Common::prefixTable('custom_reports'));
    }

    public function testFailsWithoutTheTableOfCustomReports()
    {
        $result = $this->applicationTester->run(self::COMMAND);

        $this->assertNotSame(0, $result);
        $this->assertStringContainsString('no table', $this->applicationTester->getDisplay());
    }

    public function testReportsAreCreatedWithTheirPagesAndState()
    {
        $this->addCustomReport(10, ['name' => 'Pages']);
        $this->addCustomReport(11, ['name' => 'On the page of 10', 'subcategory' => '10']);
        $this->addCustomReport(12, ['name' => 'Times', 'category' => 'General_Visitors', 'subcategory' => 'VisitTime_SubmenuTimes']);
        $this->addCustomReport(13, ['name' => 'Named page', 'category' => 'Referrers_Referrers', 'subcategory' => 'Campaigns']);
        $this->addCustomReport(14, ['name' => 'Same named page', 'category' => 'Referrers_Referrers', 'subcategory' => 'Campaigns']);
        $this->addCustomReport(15, ['name' => 'Deleted', 'status' => 'deleted']);
        $this->addCustomReport(16, ['name' => 'Paused', 'status' => 'paused']);
        $this->addCustomReport(17, ['name' => 'Visits', 'report_type' => 'evolution', 'dimensions' => '[]', 'idsite' => -1, 'multiple_idsites' => '1,2']);

        $result = $this->applicationTester->run(self::COMMAND);

        $this->assertSame(0, $result, $this->getCommandDisplayOutputErrorMessage());
        $reports = array_column((new Model())->getAllReports(), null, 'name');
        $this->assertArrayNotHasKey('Deleted', $reports);
        $this->assertCount(8, (new Model())->getAllReports());

        $pageOf = fn (string $name) => GetReportData::OWN_PAGE_PREFIX . $reports[$name]['idreport'];
        $this->assertSame(['', ''], [$reports['Pages']['category'], $reports['Pages']['subcategory']]);
        $this->assertSame(['Actions.PageUrl'], $reports['Pages']['dimensions']);
        $this->assertSame($pageOf('Pages'), $reports['On the page of 10']['subcategory']);
        $this->assertSame('VisitTime_SubmenuTimes', $reports['Times']['subcategory']);
        $this->assertSame('', $reports['Named page']['subcategory']);
        $this->assertSame($pageOf('Named page'), $reports['Same named page']['subcategory']);
        $this->assertTrue($reports['Paused']['paused']);
        $this->assertFalse($reports['Pages']['paused']);
        $this->assertSame([1, 2], $this->getSitesOf('Visits'));
    }

    public function testAReportThatCannotBeCreatedIsReportedAndTheOthersAreCreated()
    {
        GoalsApi::getInstance()->addGoal(1, 'Signup', 'url', '/signup', 'contains');
        $this->addCustomReport(10, ['name' => 'Unknown', 'metrics' => '["nb_actions_clickedurl"]']);
        $this->addCustomReport(11, ['name' => 'Goal', 'metrics' => '["goal_1_conversion","goal_1_conversion_uniq_visitors_rate"]']);

        $result = $this->applicationTester->run(self::COMMAND);

        $this->assertNotSame(0, $result);
        $this->assertStringContainsString('nb_actions_clickedurl', $this->applicationTester->getDisplay());
        $this->assertSame(['Goal'], array_column((new Model())->getAllReports(), 'name'));
    }

    public function testDryRunCreatesNothing()
    {
        $this->addCustomReport(10, ['name' => 'Pages']);
        $this->addCustomReport(11, ['name' => 'On the page of 10', 'subcategory' => '10']);

        $result = $this->applicationTester->run(self::COMMAND + ['--dry-run' => true]);

        $this->assertSame(0, $result, $this->getCommandDisplayOutputErrorMessage());
        $this->assertSame([], (new Model())->getAllReports());
    }

    public function testCanBeRestrictedToAWebsite()
    {
        $this->addCustomReport(10, ['name' => 'First']);
        $this->addCustomReport(11, ['name' => 'Second', 'idsite' => 2]);

        $this->applicationTester->run(self::COMMAND + ['--idsite' => '2']);

        $this->assertSame(['Second'], array_column((new Model())->getAllReports(), 'name'));
    }

    /**
     * @return int[]
     */
    private function getSitesOf(string $name): array
    {
        $reports = array_filter((new Model())->getAllReports(), fn (array $report) => $report['name'] === $name);

        return array_values(array_column($reports, 'idsite'));
    }

    private function addCustomReport(int $id, array $columns): void
    {
        DbHelper::createTable('custom_reports', "
            `idcustomreport` INT UNSIGNED NOT NULL,
            `idsite` INT NOT NULL,
            `report_type` VARCHAR(10) NOT NULL,
            `name` VARCHAR(50) NOT NULL,
            `description` VARCHAR(1000) NOT NULL,
            `category` VARCHAR(150) NOT NULL,
            `subcategory` VARCHAR(150) NOT NULL,
            `dimensions` TEXT NOT NULL,
            `metrics` TEXT NOT NULL,
            `segment_filter` TEXT NOT NULL,
            `status` VARCHAR(10) NOT NULL,
            `multiple_idsites` VARCHAR(2000) NULL,
            PRIMARY KEY (`idcustomreport`)");

        $row = $columns + [
            'idcustomreport' => $id,
            'idsite' => 1,
            'report_type' => 'table',
            'description' => '',
            'category' => 'CustomReports_CustomReports',
            'subcategory' => '',
            'dimensions' => '["Actions.PageUrl"]',
            'metrics' => '["nb_visits"]',
            'segment_filter' => '',
            'status' => 'active',
        ];

        Db::query(
            'INSERT INTO ' . Common::prefixTable('custom_reports') . ' (`' . implode('`, `', array_keys($row)) . '`) VALUES ('
            . implode(', ', array_fill(0, count($row), '?')) . ')',
            array_values($row)
        );
    }
}
