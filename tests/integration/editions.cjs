'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

module.exports = async function exerciseEditions({a,b,observer,directory,detail,enter,submit,form,rows,fixture,rpc,key}) {
    await a.goto(detail);
    await a.locator('a[href*="function=editions"]').first().click();
    const sourceUrl = a.url();
    assert.equal((await b.goto(sourceUrl)).status(),404);
    assert.equal((await observer.goto(sourceUrl)).status(),403);

    const repeat = form(a,'repeatCampaign');
    await enter(repeat,{name:'Collection campaign 2027',start_date:'2027-10-01'});
    const repeatFields = Object.fromEntries(await repeat.evaluate(el=>[...new FormData(el)]));
    await submit(repeat);
    await a.waitForURL(url=>url.hash==='#comparison');
    const compareUrl = a.url();
    const child = new URL(compareUrl).searchParams.get('campaign');
    assert.match(child,/^[1-9]\d*$/);
    assert.notEqual(child,new URL(detail).searchParams.get('campaign'));
    const replay = await a.request.post(sourceUrl,{form:repeatFields,maxRedirects:0});
    assert.equal(replay.status(),303);
    assert.equal(new URL(replay.headers().location,sourceUrl).searchParams.get('campaign'),child);
    assert.equal((await b.goto(compareUrl)).status(),404);

    const post = a.locator('[data-stage="ex_post"]');
    function cell(metric,side) {
        return post.locator('tr[data-metric="'+metric+'"] td[data-edition="'+side+'"]');
    }
    async function value(metric,side,expected) {
        const target = cell(metric,side);
        assert.equal(await target.count(),1);
        const raw = await target.getAttribute('data-value');
        if (expected === null) assert.equal(raw,null,await target.innerText());
        else { assert.notEqual(raw,null); assert.equal(Number(raw),expected,await target.innerText()); }
    }
    await value('survey','previous',55);
    await value('survey','current',null);
    await value('survey','delta',null);
    await value('register','previous',2.6);
    await value('register','current',null);
    await value('planned','current',120);

    const entries = rows('SELECT COUNT(*), SUM(actual_minor IS NULL), SUM(status=\'planned\') FROM lcc_test_lcc_entry WHERE campaign_id='+child);
    assert.deepEqual(entries[0],['4','4','4']);
    const newDetail=directory+'&campaign='+child;
    await a.goto(newDetail);
    const stage=a.locator('#stage-ex_post');
    if (!(await stage.evaluate(el=>el.open))) await stage.locator('summary').click();
    const card=form(a,'saveStage','ex_post');
    assert.equal(await card.locator('[name=stage_date]').inputValue(),'2027-12-01');
    for (const field of ['baseline','finding','decision']) assert.equal(await card.locator('[name='+field+']').inputValue(),'');
    assert.equal(await card.locator('[name=target]').inputValue(),'3');

    const file=path.join(__dirname,'../../examples/en/e-waste/e-waste-after.lss');
    const sid=await rpc('import_survey',[key,fs.readFileSync(file).toString('base64'),'lss','Collection campaign 2027 survey']);
    assert(Number.isInteger(sid) && sid>0);
    fixture(sid); fixture('responses',sid);
    assert.equal((await rpc('activate_survey',[key,sid])).status,'OK');
    fixture('sample',sid,60);
    await a.goto(newDetail);
    if (!(await stage.evaluate(el=>el.open))) await stage.locator('summary').click();
    const surveyForm=form(a,'linkSurvey','ex_post').filter({has:a.locator('select[name=survey_id]')});
    await surveyForm.locator('select').selectOption(String(sid));
    await submit(surveyForm);

    await a.locator('a[href*="function=report"]').first().click();
    const unlock = () => a.locator('details').evaluateAll(items=>items.forEach(el=>el.open=true));
    await unlock();
    const upload=form(a,'previewCsv');
    await upload.locator('[name=register_file]').setInputFiles({
        name:'weekly.csv',mimeType:'text/csv',
        buffer:Buffer.from('site_id,week_start,period,days_open,service_uses,notes\nPSZOK01,2027-11-01,ex_post,5,15,\n')
    });
    await submit(upload);
    await unlock();
    await submit(form(a,'confirmCsv'));
    await a.goto(compareUrl);
    await value('survey','current',60);
    await value('survey','delta',5);
    await value('register','current',3);
    assert(Math.abs(Number(await cell('register','delta').getAttribute('data-value'))-0.4)<1e-8);
    fixture('revoke_responses',sid);
    assert.equal((await a.reload()).status(),200);
    await value('survey','current',null);
    await value('survey','delta',null);
    await value('survey','previous',55);
    console.log('Repeated campaign: independent schedule, costs, register and survey; +5 pp, +0.4 uses/day, permissions and retry passed.');
    return child;
};
