'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');

module.exports = async function exerciseMetrics({base,a,b,observer,id,detail,key,rpc,fixture,form,submit,enter,expand}) {
    const example = path.resolve(__dirname, '../../examples/en/e-waste');
    const stages = ['ex_ante','mid_term','ex_post'];
    const counts = [42,50,55];
    const sids = [];
    for (const record of [
        {kind:'event',title:'Baseline count',start_date:'2026-10-01',planned_cost:'40.00'},
        {kind:'event',title:'Interim desk',start_date:'2026-11-01',due_date:'2026-11-03',planned_cost:'20.50',actual_cost:'0.00'},
    ]) {
        await a.goto(detail);
        const entry=form(a,'saveEntry').first();
        await enter(entry,record);
        await submit(entry);
    }
    const reportLink = a.locator('a[href*="function=report"]').first();
    const report = new URL(await reportLink.getAttribute('href'),base).href;
    assert.equal(new URL(report).searchParams.get('campaign'),id);
    assert.equal((await b.goto(report)).status(),404,'Reports are owner-scoped');
    assert.equal((await observer.goto(report)).status(),403,'Planner permission is required');
    const metric = (stage, name) => a.locator('tr[data-stage="'+stage+'"] td[data-metric="'+name+'"]');
    const survey = stage => metric(stage,'survey');
    const register = stage => metric(stage,'register');
    const reportPage = async () => { assert.equal((await a.goto(report)).status(),200); };
    async function state(cell, status) {
        assert.equal(await cell.getAttribute('data-state'),status,await cell.innerText());
    }
    async function ratio(cell, n, d) {
        assert.equal(await cell.getAttribute('data-numerator'),String(n),await cell.innerText());
        assert.equal(await cell.getAttribute('data-denominator'),String(d),await cell.innerText());
    }
    async function upload(csv) {
        const uploadForm=form(a,'previewCsv');
        const uploadInput=uploadForm.locator('[name=register_file]');
        await uploadInput.setInputFiles({name:'weekly-register.csv',mimeType:'text/csv',buffer:Buffer.from(csv)});
        await submit(uploadForm);
    }
    async function exportedRows() {
        const csv=await a.request.get(report+'&download=csv');
        assert.equal(csv.status(),200);
        assert.match(csv.headers()['content-type'],/text\/csv/i);
        assert.match(csv.headers()['content-disposition'],/attachment/i);
        const parser=spawnSync('python3',['-c',
            "import csv,json,sys; rows=csv.DictReader(sys.stdin); print(json.dumps({r['stage']:r for r in rows}))"
        ],{input:(await csv.text()).replace(/^\uFEFF/,''),encoding:'utf8'});
        assert.equal(parser.status,0,parser.stderr);
        return JSON.parse(parser.stdout);
    }
    async function revealControls() {
        await a.locator('details').evaluateAll(items => items.forEach(item=>item.open=true));
    }
    async function saveKey(firstAnswer) {
        await revealControls();
        const define = form(a,'saveMetric');
        await enter(define,{name:'Knows both collection details',q1:'PLACE',a1:firstAnswer,q2:'HOURS',a2:'H3',filter_q:'ELIG',filter_a:'Y',dk:'DK'});
        await submit(define);
    }

    await reportPage();
    for (const stage of stages) {
        await state(register(stage),'empty');
        assert.equal(await survey(stage).getAttribute('data-numerator'),null);
    }
    // Each native import can remap the question IDs, even with the same shared question codes.
    for (let i=0;i<stages.length;i++) {
        const file=i===0?'e-waste-before.lss':'e-waste-after.lss';
        const sid=await rpc('import_survey',[key,fs.readFileSync(path.join(example,file)).toString('base64'),'lss','Synthetic evaluation '+stages[i]]);
        assert(Number.isInteger(sid) && sid>0,JSON.stringify(sid));
        assert(!sids.includes(sid));
        sids.push(sid);
        fixture(sid);
        fixture('responses',sid);
        await a.goto(detail);
        await expand(stages[i]);
        const f=form(a,'linkSurvey',stages[i]).filter({has:a.locator('select[name=survey_id]')});
        await f.locator('select').selectOption(String(sid));
        await submit(f);
        if (i===0) {
            await reportPage();
            await saveKey('A2');
            await state(survey('ex_ante'),'inactive');
        }
        assert.equal((await rpc('activate_survey',[key,sid])).status,'OK');
        if (i===0) {
            await reportPage();
            await state(survey('ex_ante'),'ok');
            await ratio(survey('ex_ante'),0,0);
        }
        fixture('sample',sid,counts[i]);
    }
    await reportPage();
    for(const [i,stage] of stages.entries()) {
        const cell=survey(stage);
        await state(cell,'ok');
        await ratio(cell,counts[i],100);
        assert.equal(await cell.getAttribute('data-missing'),'2');
        assert.equal(await cell.getAttribute('data-unknown'),'2');
        assert.match(await cell.innerText(),new RegExp(counts[i]+'([.,]0+)?\\s*%'));
    }

    // A single anonymous survey reused on two cards must not become two independent waves.
    async function relink(stage,sid) {
        await a.goto(detail);
        await expand(stage);
        const f=form(a,'linkSurvey',stage).filter({has:a.locator('select[name=survey_id]')});
        await f.locator('select').selectOption(String(sid));
        await submit(f);
        await reportPage();
    }
    await relink('mid_term',sids[0]);
    for (const stage of stages.slice(0,2)) {
        await state(survey(stage),'reused');
        assert.equal(await survey(stage).getAttribute('data-denominator'),null);
    }
    await relink('mid_term',sids[1]);
    // An alternative valid key gives no successes; restoring it restores all three measured results.
    await saveKey('A1');
    for(const stage of stages) await ratio(survey(stage),0,100);
    await saveKey('A2');
    for(const [i,stage] of stages.entries()) await ratio(survey(stage),counts[i],100);
    fixture('revoke_responses',sids[1]);
    await reportPage();
    await state(survey('mid_term'),'forbidden');
    for(const key of ['numerator','denominator']) assert.equal(await survey('mid_term').getAttribute('data-'+key),null);
    assert(!(await survey('mid_term').innerText()).includes('50%'));
    await ratio(survey('ex_post'),55,100);
    const redacted=(await exportedRows()).mid_term;
    assert.equal(redacted.survey_state,'forbidden');
    for (const field of ['survey_numerator','survey_denominator','survey_missing','survey_dk','survey_pct','survey_delta_pp','survey_source_id']) {
        assert.equal(redacted[field],'','Revoked responses must not be exported');
    }

    fixture('responses',sids[1]);

    const csv=fs.readFileSync(path.join(example,'log-example.csv'),'utf8').trimEnd()+
        '\r\nPSZOK01,2026-08-31,mid_term,3,7,Synthetic campaign week\r\n';
    await revealControls();
    await upload(csv);
    // Preview must leave the live aggregates untouched.
    await state(register('ex_ante'),'empty');
    await revealControls();
    await submit(form(a,'confirmCsv'));
    const expected=[[24,12],[7,3],[39,15]];
    for (const [i,stage] of stages.entries()) {
        await state(register(stage),'ok');
        await ratio(register(stage),...expected[i]);
    }
    await revealControls();
    await upload(csv);
    await revealControls();
    await submit(form(a,'confirmCsv'));
    for (const [i,stage] of stages.entries()) await ratio(register(stage),...expected[i]);

    // Invalid row anywhere in the file must not partly overwrite an existing site/week.
    await revealControls();
    const pendingError=a.waitForResponse(r=>r.request().method()==='POST' && r.url().includes('plugins/direct'));
    await upload(csv.replace('before,3,5,','before,3,99,')+'PSZOK01,2026-11-17,mid_term,0,7,Invalid Tuesday\r\n');
    assert.equal((await pendingError).status(),422);
    await reportPage();
    for (const [i,stage] of stages.entries()) await ratio(register(stage),...expected[i]);
    const budget=metric('ex_post','budget');
    assert.equal(await budget.getAttribute('data-planned'),'120.00');
    assert.equal(await budget.getAttribute('data-actual'),'109.00');
    assert.equal(await budget.getAttribute('data-unknown'),'0');
    for(const [stage,planned,unknown] of [['ex_ante','40.00','1'],['mid_term','20.50','0']]) {
        const cell=metric(stage,'budget');
        assert.equal(await cell.getAttribute('data-actual'),'0.00');
        assert.equal(await cell.getAttribute('data-planned'),planned);
        assert.equal(await cell.getAttribute('data-unknown'),unknown);
    }

    // Source coverage and budget are separately visible when a week is missing one value.
    await revealControls();
    await upload('site_id,week_start,period,days_open,drop_offs,notes\r\nPSZOK01,2026-08-31,mid_term,3,,Awaiting count\r\n');
    await revealControls();
    await submit(form(a,'confirmCsv'));
    const midState=await register('mid_term').getAttribute('data-state');
    assert(['partial','no_denominator'].includes(midState));
    assert.equal(Number(await register('mid_term').getAttribute('data-denominator')),0);
    await revealControls();
    await upload(csv);
    await revealControls();
    await submit(form(a,'confirmCsv'));
    await ratio(register('mid_term'),7,3);
    const exported=await exportedRows();
    assert.deepEqual(Object.keys(exported),stages);
    for (const [i,stage] of stages.entries()) {
        assert.equal(exported[stage].survey_pct,String(counts[i]));
        assert.equal(exported[stage].survey_source_id,String(sids[i]));
        assert.equal(JSON.parse(exported[stage].survey_rule).q1,'PLACE');
        assert(exported[stage].generated_utc);
        assert.equal(exported[stage].survey_missing,'2');
        assert.equal(exported[stage].survey_dk,'2');
    }
    assert.equal(exported.ex_post.survey_delta_pp,'13');
    assert.equal(exported.ex_post.rate_delta,'0.6');
    assert.equal(exported.ex_post.register_site_weeks,'5');
    assert.equal(exported.ex_post.activities_done,'1');
    assert.deepEqual(stages.map(stage=>exported[stage].activities),['1','1','2']);

    await revealControls();
    assert.equal(await form(a,'saveMetric').isVisible(),true);
    await a.emulateMedia({media:'print'});
    const pdf=await a.pdf({format:'A4'});
    assert.equal(pdf.subarray(0,5).toString(),'%PDF-');
    const extracted=spawnSync(process.env.PDFTOTEXT || 'pdftotext',['-layout','-','-'],{input:pdf,encoding:'utf8'});
    if (extracted.error?.code!=='ENOENT' || process.env.PDFTOTEXT) {
        assert.equal(extracted.status,0,extracted.error?.message || extracted.stderr);
        assert.match(extracted.stdout,/Synthetic Green Campaign/);
        for (const score of counts) assert.match(extracted.stdout,new RegExp(score+'([.,]0+)?\\s*%'));
        console.log('Printed PDF contains the campaign name and all three computed percentages');
    }
    assert.equal(await form(a,'saveMetric').isVisible(),false,'Measurement configuration must not print');
    await a.emulateMedia({media:'screen'});
    console.log('Report verified: 42/100, 50/100, 55/100; register 24/12, 7/3, 39/15; 120.00 planned and 109.00 actual. CSV replay, correction, incomplete data, access revocation and print passed.');
};
