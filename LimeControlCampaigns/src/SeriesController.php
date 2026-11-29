<?php
// SPDX-License-Identifier: GPL-2.0-or-later

final class LccSeriesController
{
    public static function url($cid, array $params = [])
    {
        return App()->createUrl('plugins/direct', [
            'plugin' => 'LimeControlCampaigns', 'function' => 'series', 'campaign' => $cid,
        ] + $params);
    }

    public function dispatch()
    {
        $request = App()->request;
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        if ($request->requestType !== 'GET') {
            header('Allow: GET');
            throw new CHttpException(405);
        }
        if (App()->user->isGuest) {
            App()->user->setReturnUrl($request->getUrl());
            App()->getController()->redirect(App()->createUrl('admin/authentication/sa/login'));
            return;
        }
        $lang = LccPlannerController::language();
        $t = static function ($key) use ($lang) { return LccTranslations::get($lang, $key); };
        if (!LccPlannerController::canUsePlanner()) {
            throw new CHttpException(403, $t('access_denied'));
        }
        $uid = (int) App()->user->id;
        $cid = filter_var($request->getQuery('campaign'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        $planner = new LccPlannerStore(App()->db);
        if (!$cid || !($campaign = $planner->campaign($uid, $cid))) {
            throw new CHttpException(404, $t('missing'));
        }
        $download = $request->getQuery('download');
        $filtered = $request->getQuery('filtered');
        $selection = $request->getQuery('edition');
        if (!in_array($download, [null, 'csv', 'pdf'], true) || !in_array($filtered, [null, '1'], true)
            || ($selection !== null && !is_array($selection))) {
            throw new CHttpException(400, $t('invalid'));
        }
        if ($filtered === '1' && $selection === null) {
            $selection = [];
        }
        (new LccCampaignEditions(App()->db))->install();
        try {
            $series = (new LccCampaignSeries(App()->db))->build($uid, $cid, $selection);
        } catch (OutOfBoundsException $failure) {
            throw new CHttpException(404, $t('missing'));
        } catch (InvalidArgumentException $failure) {
            throw new CHttpException(400, $t('invalid'));
        }
        $selectedIds = array_column($series['editions'], 'id');
        if ($download !== null) {
            if (!$selectedIds) {
                throw new CHttpException(400, $t('invalid'));
            }
            $filename = 'campaign-' . $cid . '-editions.' . $download;
            if ($download === 'pdf') {
                $bytes = LccSeriesPdf::render($campaign, $series, $lang, $t);
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                echo $bytes;
            } else {
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                $out = fopen('php://output', 'wb');
                LccSeriesCsv::write($out, $series, $lang, $t);
                fclose($out);
            }
            return;
        }
        $params = $selection === null ? [] : ['filtered' => 1, 'edition' => $selectedIds];
        $csvUrl = self::url($cid, ['download' => 'csv'] + $params);
        $pdfUrl = self::url($cid, ['download' => 'pdf'] + $params);
        // Browsers replace the action's query string on GET. Preserve Yii's route and campaign.
        $url = self::url($cid);
        $filterUrl = explode('?', $url, 2)[0];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $filterHidden);
        $assets = App()->assetManager->publish(dirname(__DIR__) . '/assets');
        header('Content-Type: text/html; charset=UTF-8');
        require dirname(__DIR__) . '/views/series.php';
    }
}
