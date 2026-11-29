<?php
// SPDX-License-Identifier: GPL-2.0-or-later

final class LccEditionsController
{
    public static function url($cid)
    {
        return App()->createUrl('plugins/direct', [
            'plugin' => 'LimeControlCampaigns', 'function' => 'editions', 'campaign' => $cid,
        ]);
    }

    public function dispatch()
    {
        $request = App()->request;
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        if (!in_array($request->requestType, ['GET', 'POST'], true)) {
            throw new CHttpException(405);
        }
        $post = $request->requestType === 'POST';
        if (!$post && App()->user->isGuest) {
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
        $csrfName = $request->csrfTokenName;
        $csrfValue = (string) $request->csrfToken;
        $values = ['name' => '', 'start_date' => '', 'request_key' => bin2hex(random_bytes(16))];
        $error = '';
        $service = new LccCampaignEditions(App()->db);
        if ($post) {
            $submitted = $request->getPost($csrfName);
            if (!is_string($submitted) || !hash_equals($csrfValue, $submitted)) {
                throw new CHttpException(403, $t('access_denied'));
            }
            if ($request->getPost('action') !== 'repeatCampaign') {
                throw new CHttpException(400);
            }
            foreach (array_keys($values) as $field) {
                $posted = $request->getPost($field, '');
                if (!is_string($posted)) {
                    throw new CHttpException(400);
                }
                $values[$field] = $posted;
            }
        }
        $service->install();
        try {
            if ($post) {
                $newId = $service->repeat($uid, $cid, $values);
                App()->user->setFlash('lcc_edition_' . $newId, $t('edition_created'));
                $request->redirect(self::url($newId) . '#comparison', true, 303);
                return;
            }
        } catch (OutOfBoundsException $failure) {
            throw new CHttpException(404, $t('missing'));
        } catch (InvalidArgumentException $failure) {
            http_response_code(422);
            $reason = $failure->getMessage();
            $errorKeys = ['name' => 'edition_bad_name', 'start_date' => 'edition_bad_date',
                'edition_no_dates' => 'edition_no_dates', 'request_key' => 'edition_retry'];
            $error = $t($errorKeys[$reason] ?? 'invalid');
            if ($reason === 'request_key') {
                $values['request_key'] = bin2hex(random_bytes(16));
            }
        }
        $comparison = $service->comparison($uid, $cid);
        $following = $service->following($uid, $cid);
        $notice = App()->user->getFlash('lcc_edition_' . $cid);
        $assets = App()->assetManager->publish(dirname(__DIR__) . '/assets');
        header('Content-Type: text/html; charset=UTF-8');
        require dirname(__DIR__) . '/views/editions.php';
    }
}
