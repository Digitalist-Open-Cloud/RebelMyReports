<?php

namespace Piwik\Plugins\RebelMyReports;

use Piwik\Common;
use Piwik\Updater;
use Piwik\Updater\Migration\Factory as MigrationFactory;
use Piwik\Updates as PiwikUpdates;

/**
 * Reports that share the page of another report in "My Reports" name it by its number.
 */
class Updates_5_0_3 extends PiwikUpdates
{
    private MigrationFactory $migration;

    public function __construct(MigrationFactory $factory)
    {
        $this->migration = $factory;
    }

    public function getMigrations(Updater $updater)
    {
        $table = Common::prefixTable(Model::TABLE);
        $prefix = GetReportData::OWN_PAGE_PREFIX;

        return [$this->migration->db->sql(
            "UPDATE `$table` SET `subcategory` = SUBSTRING(`subcategory`, " . (strlen($prefix) + 1) . ")
             WHERE `category` = '' AND `subcategory` LIKE '" . str_replace('_', '\_', $prefix) . "%'"
        )];
    }

    public function doUpdate(Updater $updater)
    {
        $updater->executeMigrations(__FILE__, $this->getMigrations($updater));
    }
}
