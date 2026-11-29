<?php
// SPDX-License-Identifier: GPL-2.0-or-later

require_once __DIR__ . '/src/PlannerStore.php';
require_once __DIR__ . '/src/Translations.php';
require_once __DIR__ . '/src/Calendar.php';
require_once __DIR__ . '/src/PlannerController.php';

require_once __DIR__ . '/src/CampaignRegister.php';
require_once __DIR__ . '/src/SurveyIndicator.php';
require_once __DIR__ . '/src/CampaignReport.php';
require_once __DIR__ . '/src/ReportController.php';
require_once __DIR__ . '/src/CampaignEditions.php';
require_once __DIR__ . '/src/EditionsController.php';
require_once __DIR__ . '/src/CampaignSeries.php';
require_once __DIR__ . '/src/SeriesLabels.php';
require_once __DIR__ . '/src/SeriesCsv.php';
require_once __DIR__ . '/src/SeriesPdf.php';
require_once __DIR__ . '/src/SeriesController.php';

class LimeControlCampaigns extends PluginBase
{
    protected static $name = 'LimeControlCampaigns';
    protected static $description = 'LimeControl Campaigns — community campaign planning and evaluation';

    public function init()
    {
        $this->subscribe('beforeActivate');
        $this->subscribe('beforeAdminMenuRender');
        $this->subscribe('getGlobalBasePermissions');
        $this->subscribe('newDirectRequest');
        $this->subscribe('afterSurveyDelete');
    }

    public function beforeActivate()
    {
        (new LccPlannerStore(App()->db))->install();
        (new LccCampaignEditions(App()->db))->install();
    }

    public function afterSurveyDelete()
    {
        $survey = $this->getEvent()->get('model');
        if ($survey instanceof Survey) {
            (new LccPlannerStore(App()->db))->unlinkDeletedSurvey((int) $survey->sid);
        }
    }

    public function getGlobalBasePermissions()
    {
        $this->getEvent()->append('globalBasePermissions', ['lcc_planner' => [
            'title' => 'LimeControl Campaigns',
            'description' => LccTranslations::get(LccPlannerController::language(), 'permission_help'),
            'img' => 'ri-calendar-line',
            'create' => true, 'read' => false, 'update' => false,
            'delete' => false, 'import' => false, 'export' => false,
        ]]);
    }

    public function beforeAdminMenuRender()
    {
        if (LccPlannerController::canUsePlanner()) {
            $this->getEvent()->append('extraMenus', [new \LimeSurvey\Menu\Menu([
                'label' => 'LimeControl Campaigns',
                'href' => LccPlannerController::url(),
                'iconClass' => 'ri-calendar-line',
            ])]);
        }
    }

    public function newDirectRequest()
    {
        $event = $this->getEvent();
        if ($event->get('target') !== self::$name) {
            return;
        }
        if ($event->get('function') === 'series') {
            (new LccSeriesController())->dispatch();
            App()->end();
            return;
        }
        if ($event->get('function') === 'editions') {
            (new LccEditionsController())->dispatch();
            App()->end();
            return;
        }
        if ($event->get('function') === 'report') {
            (new LccReportController())->dispatch();
            App()->end();
            return;
        }
        if ($event->get('function') !== 'index') {
            throw new CHttpException(404);
        }
        (new LccPlannerController(new LccPlannerStore(App()->db)))->dispatch();
        App()->end();
    }
}
