<?php

namespace Piwik\Plugins\RebelMyReports\Commands;

use Exception;
use Piwik\Cache;
use Piwik\Common;
use Piwik\Container\StaticContainer;
use Piwik\Context;
use Piwik\Db;
use Piwik\Plugin\ConsoleCommand;
use Piwik\Plugins\RebelMyReports\GetReportData;
use Piwik\Plugins\RebelMyReports\Model;
use Piwik\Plugins\RebelMyReports\ReportManager;
use Piwik\Plugins\SitesManager\API as SitesManagerApi;

/**
 * Creates a report for each report definition of the CustomReports plugin. Only reads its table.
 */
class ImportCustomReports extends ConsoleCommand
{
    private const SOURCE_TABLE = 'custom_reports';
    private const SOURCE_DEFAULT_CATEGORY = 'CustomReports_CustomReports';
    private const ALL_WEBSITES = 0;
    private const MULTIPLE_WEBSITES = -1;

    /** @var array<string, string> "site|category|page in CustomReports" => page ID here */
    private array $pages = [];

    protected function configure()
    {
        $this->setName('rebelmyreports:import-customreports');
        $this->setDescription('Creates a report for each report of the CustomReports plugin. Archived data is not copied.');
        $this->setHelp(
            "Deleted reports are left out and paused reports stay paused. Running it again creates\n"
            . "the reports again, so use --dry-run first to see which reports cannot be created.\n\n"
            . "  ./console rebelmyreports:import-customreports --dry-run\n"
            . '  ./console rebelmyreports:import-customreports --idsite=3'
        );
        $this->addRequiredValueOption('idsite', null, 'Only import the reports of this website.');
        $this->addNoValueOption('dry-run', null, 'Check the reports without creating them.');
    }

    protected function doExecute(): int
    {
        $table = Common::prefixTable(self::SOURCE_TABLE);
        if (!Db::fetchOne('SHOW TABLES LIKE ?', [$table])) {
            $this->getOutput()->writeln("<error>There is no table $table.</error>");

            return self::FAILURE;
        }

        $onlySite = (int) $this->getInput()->getOption('idsite');
        $dryRun = (bool) $this->getInput()->getOption('dry-run');
        $allSites = SitesManagerApi::getInstance()->getAllSitesId();
        $reportManager = StaticContainer::get(ReportManager::class);
        $failed = 0;

        $rows = Db::fetchAll("SELECT * FROM `$table` WHERE `status` <> 'deleted' ORDER BY `idcustomreport`");
        foreach ($rows as $row) {
            $idSite = (int) $row['idsite'];
            $idSites = $idSite === self::MULTIPLE_WEBSITES
                ? array_map('intval', array_filter(explode(',', (string) $row['multiple_idsites'])))
                : [$idSite];

            foreach ($idSites as $idSite) {
                $allWebsites = $idSite === self::ALL_WEBSITES;
                // A report for all websites is checked against one of them.
                $idSite = $allWebsites ? (int) reset($allSites) : $idSite;
                if ($onlySite && ($allWebsites || $idSite !== $onlySite)) {
                    continue;
                }

                $label = sprintf('%d "%s" (website %s)', $row['idcustomreport'], $row['name'], $allWebsites ? 'all' : $idSite);
                try {
                    $idMyReport = Context::executeWithQueryParameters(
                        ['idSite' => $idSite],
                        fn () => $this->import($reportManager, $row, $idSite, $allWebsites, $dryRun)
                    );
                    $this->getOutput()->writeln($dryRun ? "<info>OK</info> $label" : "<info>Created $idMyReport</info> from $label");
                } catch (Exception $e) {
                    $failed++;
                    $this->getOutput()->writeln("<error>Failed</error> $label: " . $e->getMessage());
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function import(ReportManager $reportManager, array $row, int $idSite, bool $allWebsites, bool $dryRun): int
    {
        $category = $row['category'] === self::SOURCE_DEFAULT_CATEGORY ? '' : $row['category'];
        $categoryId = $category !== '' ? $category : GetReportData::DEFAULT_CATEGORY;
        $sourcePage = (string) $row['subcategory'];
        $isCorePage = isset($reportManager->getPages($idSite)[$categoryId]['pages'][$sourcePage]);

        // A page CustomReports made is the page of the first report imported to it.
        $pageKey = ($allWebsites ? 'all' : $idSite) . "|$categoryId|";
        $subcategory = $isCorePage ? $sourcePage : ($this->pages[$pageKey . $sourcePage] ?? '');

        $definition = [
            'name' => $row['name'],
            'description' => $row['description'],
            'report_type' => $row['report_type'],
            'dimensions' => json_decode($row['dimensions'], true) ?: [],
            'metrics' => json_decode($row['metrics'], true) ?: [],
            'segment_filter' => $row['segment_filter'],
            'category' => $category,
            'subcategory' => $dryRun ? ($isCorePage ? $sourcePage : '') : $subcategory,
            'sort_metric' => '',
            'sort_order' => Model::SORT_DESC,
            'row_limit' => 0,
            'metric_filters' => [],
        ];

        if ($dryRun) {
            $reportManager->validate($idSite, $definition, $allWebsites);

            return 0;
        }

        $idMyReport = $reportManager->addReport($idSite, $definition, $allWebsites);
        // The pages are cached, and the next report may go on the page of this one.
        Cache::getTransientCache()->flushAll();
        if ($row['status'] === 'paused') {
            $reportManager->pauseReport($reportManager->getReport($idSite, $idMyReport));
        }

        if ($subcategory === '') {
            $ownPage = GetReportData::getSubcategoryIdOf($reportManager->getReport($idSite, $idMyReport));
            // Other reports name the page by the ID of this report, or by the name they share.
            $this->pages[$pageKey . $row['idcustomreport']] = $ownPage;
            if ($sourcePage !== '') {
                $this->pages[$pageKey . $sourcePage] = $ownPage;
            }
        }

        return $idMyReport;
    }
}
