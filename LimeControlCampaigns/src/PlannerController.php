<?php
// SPDX-License-Identifier: GPL-2.0-or-later

final class LccPlannerController
{
    private $store;

    public function __construct(LccPlannerStore $store)
    {
        $this->store = $store;
    }

    public static function url(array $params = [])
    {
        return App()->createUrl('plugins/direct', ['plugin' => 'LimeControlCampaigns', 'function' => 'index'] + $params);
    }

    public static function language()
    {
        // plugins/direct starts with the site's default locale, independently of the admin session.
        $adminLanguage = App()->hasComponent('session') ? (App()->session['adminlang'] ?? null) : null;
        $lang = substr(strtolower(is_string($adminLanguage) && $adminLanguage !== '' ? $adminLanguage : (string) App()->language), 0, 2);
        return in_array($lang, ['pl', 'de'], true) ? $lang : 'en';
    }

    public static function canUsePlanner()
    {
        return !App()->user->isGuest && Permission::model()->hasGlobalPermission('lcc_planner', 'create');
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
        if (App()->user->isGuest && !$post) {
            App()->user->setReturnUrl($request->getUrl());
            App()->getController()->redirect(App()->createUrl('admin/authentication/sa/login'));
            return;
        }
        $lang = self::language();
        $t = static function ($key) use ($lang) { return LccTranslations::get($lang, $key); };
        if (!self::canUsePlanner()) {
            throw new CHttpException(403, $t('access_denied'));
        }
        $uid = (int) App()->user->id;
        $csrfName = $request->csrfTokenName;
        $csrfValue = (string) $request->csrfToken;
        if ($post) {
            $submitted = $request->getPost($csrfName);
            if (!is_string($submitted) || !hash_equals($csrfValue, $submitted)) {
                throw new CHttpException(403, $t('access_denied'));
            }
        }

        $campaignId = self::id($post ? $request->getPost('campaign') : $request->getQuery('campaign'), true);
        $editing = self::id($request->getQuery('edit'), true);
        $campaign = $campaignId ? $this->store->campaign($uid, $campaignId) : null;
        if ($campaignId && !$campaign) {
            throw new CHttpException(404, $t('missing'));
        }

        $error = '';
        $values = [];
        if ($post) {
            $values = $this->formValues($request);
            try {
                if ($values['action'] === 'saveEntry') {
                    $editing = self::id($request->getPost('entry'), true);
                }
                $campaignId = $this->save($uid, $campaignId, $editing, $values);
                App()->user->setFlash('lcc_saved_' . $campaignId, true);
                $anchor = '';
                $params = ['campaign' => $campaignId];
                if (in_array($values['action'], ['saveStage', 'linkSurvey'], true)) {
                    $anchor = '#stage-' . $values['stage'];
                    $params['stage'] = $values['stage'];
                } elseif ($values['action'] === 'saveEntry') {
                    $date = $values['kind'] === 'task' ? $values['due_date'] : $values['start_date'];
                    $params['month'] = substr($date, 0, 7);
                    $anchor = '#agenda';
                }
                $request->redirect(self::url($params) . $anchor, true, 303);
                return;
            } catch (OutOfBoundsException $e) {
                throw new CHttpException(404, $t('missing'));
            } catch (InvalidArgumentException $e) {
                http_response_code(422);
                $field = $e->getMessage();
                $error = $field === 'unavailable_survey' ? $t($field) : $t('invalid');
                if (isset($values[$field]) && $t($field) !== $field) {
                    $error .= ' ' . $t($field);
                }
            }
        }
        $notice = App()->user->getFlash('lcc_saved_' . $campaignId) ? $t('saved') : '';
        $campaigns = $this->store->campaigns($uid);
        $entries = $campaign ? $this->store->entries($uid, $campaignId) : [];
        if ($editing && !in_array($editing, array_map('intval', array_column($entries, 'id')), true)) {
            throw new CHttpException(404, $t('missing'));
        }
        $stages = $campaign ? $this->store->stages($uid, $campaignId) : [];
        $surveys = $campaign ? $this->surveyChoices($uid, $lang) : [];
        $surveyUrls = [];
        foreach ($stages as $stage) {
            $sid = $stage['survey_id'];
            if ($sid && isset($surveys[$sid])) {
                $surveyUrls[$sid] = App()->createUrl('surveyAdministration/view', ['surveyid' => $sid]);
            }
        }
        $openStage = $values['stage'] ?? $request->getQuery('stage');
        $openStage = in_array($openStage, LccPlannerStore::STAGES, true) ? $openStage : '';
        $month = LccCalendar::month($request->getQuery('month'));
        $totals = self::budget($entries);
        $url = self::url();
        $cssUrl = App()->assetManager->publish(dirname(__DIR__) . '/assets') . '/planner.css';
        $adminUrl = App()->createUrl('admin/index');
        $canCreate = true;
        header('Content-Type: text/html; charset=UTF-8');
        require dirname(__DIR__) . '/views/planner.php';
    }

    private static function id($value, $allowZero = false)
    {
        if ($allowZero && ($value === null || $value === '' || $value === '0' || $value === 0)) {
            return 0;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if (!$id) {
            throw new CHttpException(404);
        }
        return $id;
    }

    private function formValues($request)
    {
        $values = [];
        $fields = ['action', 'entry', 'stage', 'survey_id', 'name', 'organisation', 'goal', 'currency',
            'kind', 'title', 'owner_name', 'start_date', 'event_time', 'location', 'due_date', 'status', 'planned_cost', 'actual_cost',
            'notes', 'stage_date', 'question', 'indicator', 'baseline', 'target', 'source', 'finding', 'decision',
            'request_key'];
        foreach ($fields as $field) {
            $value = $request->getPost($field);
            if ($value !== null) {
                if (!is_string($value)) {
                    throw new CHttpException(400);
                }
                $values[$field] = $value;
            }
        }
        $criteria = $request->getPost('criteria', []);
        if (!is_array($criteria) || count($criteria) > 5 || count(array_filter($criteria, 'is_string')) !== count($criteria)) {
            throw new CHttpException(400);
        }
        $values['criteria'] = array_values($criteria);
        return $values + ['action' => ''];
    }

    private function save($uid, $campaignId, $entryId, array $values)
    {
        if ($values['action'] === 'createCampaign' && !$campaignId) {
            return $this->store->createCampaign($uid, $values);
        }
        if (!$campaignId) {
            throw new CHttpException(404);
        }
        switch ($values['action']) {
            case 'updateCampaign':
                $this->store->updateCampaign($uid, $campaignId, $values);
                break;
            case 'saveEntry':
                $this->store->saveEntry($uid, $campaignId, $entryId, $values);
                break;
            case 'removeEntry':
                $this->store->removeEntry($uid, $campaignId, self::id($values['entry'] ?? null));
                break;
            case 'saveStage':
                $this->store->saveStage($uid, $campaignId, $values['stage'] ?? '', $values);
                break;
            case 'linkSurvey':
                if (!array_key_exists('survey_id', $values)) {
                    throw new CHttpException(400);
                }
                $sid = $values['survey_id'] === '' ? null : self::id($values['survey_id']);
                if ($sid !== null && (!Survey::model()->exists('sid = :sid', [':sid' => $sid])
                    || !Permission::model()->hasSurveyPermission($sid, 'surveycontent', 'read', $uid))) {
                    throw new InvalidArgumentException('unavailable_survey');
                }
                $this->store->linkSurvey($uid, $campaignId, $values['stage'] ?? '', $sid);
                // The survey may have been removed after the access check but before the stage update.
                if ($sid !== null && !Survey::model()->exists('sid = :sid', [':sid' => $sid])) {
                    $this->store->unlinkDeletedSurvey($sid);
                    throw new InvalidArgumentException('unavailable_survey');
                }
                break;
            default:
                throw new CHttpException(400);
        }
        return $campaignId;
    }

    private function surveyChoices($uid, $lang)
    {
        $choices = [];
        // The native survey-list scope and the right to read survey content are distinct.
        $allowed = [];
        if (Permission::model()->hasGlobalPermission('surveys', 'read', $uid)) {
            $surveys = Survey::model()->with('languagesettings')->findAll();
        } else {
            foreach (App()->db->createCommand()->select('sid')->from('{{surveys}}')->queryColumn() as $sid) {
                if (Permission::model()->hasSurveyPermission((int) $sid, 'surveycontent', 'read', $uid)) {
                    $allowed[] = (int) $sid;
                }
            }
            $surveys = $allowed ? Survey::model()->with('languagesettings')->findAllByPk($allowed) : [];
        }
        foreach ($surveys as $survey) {
            $settings = $survey->languagesettings;
            $localized = $settings[$lang] ?? $settings[$survey->language] ?? null;
            $choices[(int) $survey->sid] = $localized ? (string) $localized->surveyls_title : (string) $survey->sid;
        }
        natcasesort($choices);
        return $choices;
    }

    public static function budget(array $entries)
    {
        $planned = 0;
        $actual = 0;
        $unknown = 0;
        foreach ($entries as $entry) {
            $planned += (int) str_replace('.', '', $entry['planned_cost']);
            if ($entry['actual_cost'] === null) {
                ++$unknown;
            } else {
                $actual += (int) str_replace('.', '', $entry['actual_cost']);
            }
        }
        $money = static function ($cents) {
            $value = abs($cents);
            return ($cents < 0 ? '-' : '') . intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
        };
        return ['planned' => $money($planned), 'actual' => $money($actual),
            'difference' => $money($planned - $actual), 'unknown' => $unknown];
    }
}
