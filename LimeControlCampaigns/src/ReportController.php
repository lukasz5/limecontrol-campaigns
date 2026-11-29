<?php
// SPDX-License-Identifier: GPL-2.0-or-later

final class LccReportController
{
    public static function url($cid, array $params = [])
    {
        return App()->createUrl('plugins/direct', ['plugin'=>'LimeControlCampaigns','function'=>'report','campaign'=>$cid] + $params);
    }

    public function dispatch()
    {
        $request = App()->request;
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        if (!in_array($request->requestType, ['GET','POST'], true)) {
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
        $cid = filter_var($request->getQuery('campaign'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        $planner = new LccPlannerStore(App()->db);
        if (!$cid || !($campaign = $planner->campaign($uid, $cid))) {
            throw new CHttpException(404, $t('missing'));
        }
        $csrfName = $request->csrfTokenName;
        $csrfValue = (string) $request->csrfToken;
        if ($post && (!is_string($submitted = $request->getPost($csrfName)) || !hash_equals($csrfValue, $submitted))) {
            throw new CHttpException(403, $t('access_denied'));
        }
        $service = new LccCampaignReport(App()->db);
        $service->install(); // Also covers an already-active 0.1 installation upgraded in place.
        $register = new LccCampaignRegister(App()->db);
        $url = self::url($cid);
        $plannerUrl = LccPlannerController::url(['campaign'=>$cid]);
        $error = '';
        $ruleInput = [];
        $pending = null;
        $notice = App()->user->getFlash('lcc_report_' . $cid);
        // Only digests and a token live in the native session, which can use a bounded database column.
        $sessionKey = 'lcc_register_preview';
        $ticket = App()->user->getState($sessionKey);
        if ($ticket && $ticket['expires'] < time()) {
            App()->user->removeState($sessionKey);
            $ticket = null;
        }
        if ($post) {
            try {
                switch ($request->getPost('action')) {
                    case 'saveMetric':
                        foreach (LccCampaignReport::RULE_FIELDS as $key) {
                            $ruleInput[$key] = $request->getPost($key, '');
                        }
                        $revision = filter_var($request->getPost('revision'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
                        if ($revision === false) {
                            throw new InvalidArgumentException('stale_rule');
                        }
                        $service->saveDefinition($uid, $cid, $ruleInput, $revision);
                        App()->user->setFlash('lcc_report_' . $cid, $t('saved'));
                        break;
                    case 'previewCsv':
                        // A rejected replacement file must never leave an old preview confirmable.
                        App()->user->removeState($sessionKey);
                        $pending = null;
                        $file = CUploadedFile::getInstanceByName('register_file');
                        if (!$file || $file->getError() !== UPLOAD_ERR_OK || $file->getSize() > LccCampaignRegister::MAX_BYTES) {
                            throw new InvalidArgumentException('csv_upload');
                        }
                        $bytes = file_get_contents($file->getTempName(), false, null, 0, LccCampaignRegister::MAX_BYTES + 1);
                        if ($bytes === false) {
                            throw new InvalidArgumentException('csv_upload');
                        }
                        $rows = $register->parse($bytes);
                        $plan = $register->preview($uid, $cid, $rows);
                        $token = bin2hex(random_bytes(24));
                        App()->user->setState($sessionKey, ['uid'=>$uid, 'cid'=>$cid, 'expires'=>time()+900,
                            'token'=>$token, 'digest'=>hash('sha256', $bytes), 'signature'=>$plan['signature']]);
                        $pending = ['rows'=>$rows, 'plan'=>$plan, 'token'=>$token, 'payload'=>base64_encode($bytes)];
                        break;
                    case 'confirmCsv':
                        $token = $request->getPost('token');
                        $payload = $request->getPost('payload');
                        if (!$ticket || $ticket['uid'] !== $uid || $ticket['cid'] !== $cid
                            || !is_string($token) || !hash_equals($ticket['token'], $token)
                            || !is_string($payload) || strlen($payload) > 4 * ceil(LccCampaignRegister::MAX_BYTES / 3)) {
                            throw new InvalidArgumentException('csv_expired');
                        }
                        $bytes = base64_decode($payload, true);
                        if ($bytes === false || !hash_equals($ticket['digest'], hash('sha256', $bytes))) {
                            throw new InvalidArgumentException('csv_expired');
                        }
                        $changes = $register->import($uid, $cid, $register->parse($bytes), $ticket['signature']);
                        App()->user->removeState($sessionKey);
                        App()->user->setFlash('lcc_report_' . $cid, sprintf($t('csv_result'), $changes['new'], $changes['changed'], $changes['same']));
                        break;
                    default:
                        throw new CHttpException(400);
                }
                if ($pending === null) {
                    $request->redirect($url . '#results', true, 303);
                    return;
                }
            } catch (InvalidArgumentException $failure) {
                http_response_code(422);
                $parts = explode(':', $failure->getMessage(), 2);
                $error = $t($parts[0]);
                if (isset($parts[1]) && ctype_digit($parts[1])) {
                    $error .= ' ' . sprintf($t('csv_line'), $parts[1]);
                }
                if ($parts[0] === 'csv_stale') {
                    App()->user->removeState($sessionKey);
                    $pending = null;
                }
            }
        }
        $data = $service->build($uid, $cid);
        if (!$post && $request->getQuery('download') === 'csv') {
            $this->export($campaign, $data);
            return;
        }
        $assets = App()->assetManager->publish(dirname(__DIR__) . '/assets');
        $rule = $ruleInput + $data['rule'];
        header('Content-Type: text/html; charset=UTF-8');
        require dirname(__DIR__) . '/views/report.php';
    }

    private function export(array $campaign, array $data)
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="campaign-' . (int) $campaign['id'] . '-report.csv"');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        $write = static function (array $row) use ($out) { fputcsv($out, $row, ',', '"', ''); };
        $rule = $data['rule']['revision']
            ? json_encode(array_intersect_key($data['rule'], LccCampaignReport::EMPTY_RULE), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            : '';
        $headers = ['stage','period_from','period_through','survey_rule_revision','survey_state','survey_numerator','survey_denominator',
            'survey_pct','survey_delta_pp','survey_missing','survey_dk','register_state','register_uses','register_days_open',
            'uses_per_open_day','rate_delta','register_site_weeks','register_incomplete_rows','register_first','register_last',
            'activities','activities_done','currency','planned','actual_known','actual_unknown','generated_utc','survey_source_id','survey_rule'];
        $write($headers);
        foreach ($data['stages'] as $stage=>$row) {
            $m = $row['survey']; $r = $row['register']; $b = $row['budget'];
            $write([$stage,$row['from'],$row['to'],$data['rule']['revision'],$m['state'],$m['numerator'],$m['denominator'],
                self::rounded($m['value']),self::rounded($m['delta']),$m['missing'],$m['unknown'],$r['state'],$r['rows'] ? $r['numerator'] : null,$r['rows'] ? $r['denominator'] : null,
                self::rounded($r['value']),self::rounded($r['delta']),$r['rows'],$r['incomplete'],$r['first'],$r['last'],count($row['entries']),
                count(array_keys(array_column($row['entries'],'status'),'done',true)),$campaign['currency'],$b['planned'],$b['actual'],$b['unknown'],
                $data['generated_utc'],$m['source_id'] ?? null,$rule]);
        }
        $b = $data['outsideBudget'];
        if ($data['unassigned']) {
            $row = array_fill_keys($headers, '');
            $row['stage'] = 'unassigned';
            $row['activities'] = count($data['unassigned']);
            $row['activities_done'] = count(array_keys(array_column($data['unassigned'], 'status'), 'done', true));
            $row['currency'] = $campaign['currency'];
            $row['planned'] = $b['planned'];
            $row['actual_known'] = $b['actual'];
            $row['actual_unknown'] = $b['unknown'];
            $row['generated_utc'] = $data['generated_utc'];
            $write($row);
        }
        fclose($out);
    }

    private static function rounded($value)
    {
        return $value === null ? '' : round($value, 6);
    }
}
