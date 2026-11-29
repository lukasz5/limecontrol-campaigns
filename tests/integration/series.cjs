'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');

module.exports = async function exerciseSeries({a,b,observer,directory,detail,enter,submit,form,rows,fixture,rpc,key,editionId}) {
    const root = new URL(detail).searchParams.get('campaign');
    const sid2027 = rows("SELECT survey_id FROM lcc_test_lcc_stage WHERE campaign_id="+editionId+" AND stage='ex_post'")[0][0];
    fixture('responses',sid2027);
    await a.goto(directory+'&campaign='+editionId);
    await a.locator('a[href*="function=editions"]').first().click();
    const repeat = form(a,'repeatCampaign');
    const thirdName = 'Zbiórka 2028';
    await enter(repeat,{name:thirdName,start_date:'2028-10-01'});
    await submit(repeat);
    await a.waitForURL(url=>url.hash==='#comparison');
    const third = new URL(a.url()).searchParams.get('campaign');
    assert.match(third,/^[1-9]\d*$/);
    async function editCost(id, title, fields) {
        const entry = rows("SELECT id FROM lcc_test_lcc_entry WHERE campaign_id="+id+" AND title='"+title+"'")[0][0];
        await a.goto(directory+'&campaign='+id+'&edit='+entry);
        const editor = form(a,'saveEntry').filter({has:a.locator('input[name=entry][value="'+entry+'"]')});
        await enter(editor,fields);
        await submit(editor);
    }
    await editCost(editionId,'Collection open day',{actual_cost:'70.00'});
    await editCost(editionId,'Printed opening hours',{actual_cost:'30.00'});
    await editCost(third,'Printed opening hours',{planned_cost:'25.50'});
    await a.goto(directory+'&campaign='+third);
    const source = path.join(__dirname,'../../examples/en/e-waste/e-waste-after.lss');
    const sid2028 = await rpc('import_survey',[key,fs.readFileSync(source).toString('base64'),'lss',thirdName]);
    assert(Number.isInteger(sid2028) && sid2028>0);
    fixture(sid2028); fixture('responses',sid2028);
    assert.equal((await rpc('activate_survey',[key,sid2028])).status,'OK');
    fixture('sample',sid2028,58);
    await a.reload();
    const expand = async () => a.locator('details').evaluateAll(nodes=>nodes.forEach(el=>el.open=true));
    await expand();
    const surveyForm = form(a,'linkSurvey','ex_post').filter({has:a.locator('select[name=survey_id]')});
    await surveyForm.locator('select').selectOption(String(sid2028));
    await submit(surveyForm);
    await a.locator('a[href*="function=report"]').first().click();
    await expand();
    const preview = form(a,'previewCsv');
    await preview.locator('[name=register_file]').setInputFiles({
        name:'third.csv',mimeType:'text/csv',
        buffer:Buffer.from('site_id,week_start,period,days_open,service_uses,notes\nTEST,2028-11-06,ex_post,5,14,\n'),
    });
    await submit(preview); await expand(); await submit(form(a,'confirmCsv'));
    await a.goto(detail);
    await a.locator('#series-link').click();
    const seriesUrl = a.url();
    const reportRow = (id,metric) => a.locator('tr[data-stage="ex_post"][data-metric="'+metric+'"][data-edition="'+id+'"]');
    async function value(id,metric,field,expected) {
        const cell = reportRow(id,metric).locator('[data-field="'+field+'"]');
        const raw = await cell.getAttribute('data-value');
        if (expected === null) assert.equal(raw,null);
        else { assert(raw !== null); assert(Math.abs(Number(raw)-expected)<1e-6, String(raw)+' vs '+expected); }
    }
    for (const [id,percent,delta,rate,rateChange] of [[root,55,null,2.6,null],[editionId,60,5,3,0.4],[third,58,-2,2.8,-0.2]]) {
        await value(id,'survey','value',percent); await value(id,'survey','delta',delta);
        await value(id,'register','value',rate); await value(id,'register','delta',rateChange);
    }
    await value(root,'actual','value',109);
    await value(editionId,'actual','value',100);
    await value(editionId,'actual','delta',-9);
    await value(third,'actual','value',null);
    await value(third,'actual','delta',null);
    await value(third,'planned','value',126);
    await value(third,'planned','delta',6);
    await value(editionId,'planned','delta',0);

    const positiveRows = async () => assert.equal(await a.locator('tr[data-stage="ex_post"][data-metric="survey"]').count(),3);
    await positiveRows();
    const absolute = href=>new URL(href,seriesUrl).href;
    async function downloads() {
        const csvUrl = absolute(await a.locator('#series-csv').getAttribute('href'));
        const pdfUrl = absolute(await a.locator('#series-pdf').getAttribute('href'));
        const csv = await a.request.get(csvUrl);
        const pdf = await a.request.get(pdfUrl);
        for (const [response,type] of [[csv,'text/csv'],[pdf,'application/pdf']]) {
            assert.equal(response.status(),200);
            assert(response.headers()['content-type'].includes(type),response.headers()['content-type']);
            assert.match(response.headers()['content-disposition'],/^attachment;/);
            assert.match(response.headers()['cache-control'],/no-store/);
        }
        const bytes = await pdf.body();
        assert.equal(bytes.subarray(0,5).toString(),'%PDF-');
        const extracted = spawnSync(process.env.PDFTOTEXT || 'pdftotext',['-layout','-','-'],{input:bytes});
        if (extracted.error && extracted.error.code !== 'ENOENT') throw extracted.error;
        if (!extracted.error) assert.equal(extracted.status,0);
        return {csv:(await csv.body()).toString('utf8'),pdf:extracted.error ? null : extracted.stdout.toString(),csvUrl,pdfUrl};
    }
    let output=await downloads();
    assert(output.csv.includes(thirdName));
    assert.match(output.csv,/,100.00,EUR,.*,2026,-9.00,EUR,/);
    assert.match(output.csv,/,58,.*,2027,-2,/);
    if (output.pdf!==null) {
        assert(output.pdf.includes(thirdName));
        assert(output.pdf.replace(/\s/g,'').includes('58%'));
    }
    for (const url of [seriesUrl,output.csvUrl,output.pdfUrl]) {
        assert.equal((await b.request.get(url)).status(),404);
        assert.equal((await observer.request.get(url)).status(),403);
    }
    const filter=a.locator('#series-filter');
    await filter.locator('input[value="'+editionId+'"][type=checkbox]').uncheck();
    await submit(filter);
    assert.equal(await reportRow(editionId,'survey').count(),0);
    await value(third,'survey','delta',null);
    output=await downloads();
    assert(!output.csv.includes('Collection campaign 2027'));
    if (output.pdf!==null) assert(!output.pdf.includes('Collection campaign 2027'));
    assert((await a.request.get(seriesUrl+'&filtered=1&download=pdf')).status()===400);
    await a.goto(seriesUrl);
    fixture('revoke_responses',sid2028);
    await a.reload();
    await value(third,'survey','value',null);
    await value(editionId,'survey','value',60);
    output=await downloads();
    assert(!output.csv.includes(',58,'));
    if (output.pdf!==null) assert(!output.pdf.replace(/\s/g,'').includes('58%'));
    console.log('Series through native manager: three annual editions, signed changes, pending/zero, filtered PDF/CSV and live permission checks passed.');
};
