'use strict';

// Run only against a disposable LimeSurvey install and its local PHP console.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require(process.env.PLAYWRIGHT || 'playwright');
const base = process.env.LCC_BASE;
const plugin = 'LimeControlCampaigns';
assert(['127.0.0.1','localhost'].includes(new URL(base).hostname), 'Disposable loopback instance required');

function fixture(...args) {
    execFileSync(process.env.LCC_PHP || 'php',
        ['application/commands/console.php','planneraccounts',...args.map(String)],
        {cwd:process.env.LCC_TREE,env:{...process.env,YII_CONSOLE_COMMANDS:__dirname}});
}
async function login(page, user, password, language) {
    await page.goto(base+'/index.php/admin/authentication/sa/login');
    await page.locator('#user').fill(user);
    await page.locator('#password').fill(password);
    await page.locator('select[name=loginlang]').selectOption(language || 'en', {force:true});
    await page.locator('[name=login_submit]').click();
    await page.locator('#user').waitFor({state:'detached'});
}
async function install(page,name,file,updating=false) {
    const manager=base+'/index.php/admin/pluginmanager/sa';
    await page.goto(manager+'/index');
    const token=page.locator('input[type=hidden][name*=csrf i]').first();
    const reply=await page.request.post(manager+'/upload',{timeout:180000,multipart:{
        [await token.getAttribute('name')]:await token.inputValue(),
        the_file:{name:path.basename(file),mimeType:'application/zip',buffer:fs.readFileSync(file)}
    }});
    assert.match(reply.url(),/uploadConfirm/i);
    await page.goto(reply.url());
    const confirm=page.locator('form[action*=installUploadedPlugin]');
    assert.equal(await confirm.locator('[name=isUpdate]').inputValue(),String(updating),'Native installation/upgrade mode');
    await confirm.locator('button[type=submit],input[type=submit]').last().click({timeout:180000});
    await page.goto(manager+'/index?pageSize=100');
    const pluginRow=page.locator('tr[data-id]').filter({hasText:name}).first();
    const pluginId=await pluginRow.getAttribute('data-id');
    if (updating) {
        await page.goto(manager+'/configure?id='+pluginId);
        const meta=page.locator('#overview .row').filter({has:page.getByText('Version:',{exact:true})});
        assert.equal((await meta.locator('.col-md-8').innerText()).trim(),'0.4.0');
        console.log('Updated through the native ZIP manager:',name);
        return;
    }
    await page.request.post(manager+'/activate',{form:{
        [await token.getAttribute('name')]:await token.inputValue(),pluginId
    }}).then(r=>assert.equal(r.status(),200));
    console.log('Installed through the native ZIP manager:',name);
}
const directory=base+'/index.php/plugins/direct?'+new URLSearchParams({plugin,function:'index'});
const dbDsn=process.env.LCC_DSN;
const dbMatch=/^mysql:unix_socket=([^;]+);dbname=campaign_test$/.exec(dbDsn);
assert(dbMatch,'A local disposable database is required');
function rows(query){
    return execFileSync('mariadb',['--no-defaults','--user=root','--socket='+dbMatch[1],'-N','-B','campaign_test','-e',query],{encoding:'utf-8'}).trimEnd().split('\n').filter(Boolean).map(s=>s.split('\t'));
}
function form(page,action,stage) {
    let selector=page.locator('form').filter({has:page.locator('input[name=action][value="'+action+'"]')});
    if(stage) selector=selector.filter({has:page.locator('input[name=stage][value="'+stage+'"]')});
    return selector;
}
async function enter(form,fields){
    for(const [name,value] of Object.entries(fields)){
        const input=form.locator('[name="'+name+'"]');
        if(await input.evaluate(el=>el.tagName)==='SELECT') await input.selectOption(value);
        else await input.fill(value);
    }
}
async function submit(form) {
    await form.locator('button[type=submit],input[type=submit],button:not([type])').last().click();
}
async function run(){
    const browser=await chromium.launch(process.env.CHROMIUM?{executablePath:process.env.CHROMIUM}:{});
    const sessions=[];
    async function actor(user,password,language){
        const context=await browser.newContext({viewport:{width:1200,height:900}});
        sessions.push(context);
        const page=await context.newPage();
        page.setDefaultTimeout(7000);
        await login(page,user,password,language);
        return page;
    }
    try {
        const admin=await actor(process.env.LCC_LOGIN,process.env.LCC_PASSWORD);
        if(process.env.LCC_ELECTIONS_ZIP) await install(admin,'LimeControlElectionPolls',process.env.LCC_ELECTIONS_ZIP);
        await install(admin,plugin,process.env.LCC_UPGRADE_FROM || process.env.LCC_ARCHIVE);
        fixture();
        const a=await actor('lcc_coord_a',process.env.LCC_STAFF_PASSWORD);
        const b=await actor('lcc_coord_b',process.env.LCC_STAFF_PASSWORD);
        const observer=await actor('lcc_observer',process.env.LCC_STAFF_PASSWORD);
        await a.goto(base+'/index.php/admin');
        const menu=a.locator('a[href*="plugin=LimeControlCampaigns"]');
        assert(await menu.count()>0,'No link in global administration menu');
        const menuUrl=await menu.first().getAttribute('href');
        assert(!new URL(menuUrl,base).searchParams.has('sid'));
        await a.goto(new URL(menuUrl,base).href);
        assert.equal(rows('SELECT COUNT(*) FROM lcc_test_surveys')[0][0],'0');
        let fields=form(a,'createCampaign');
        await enter(fields,{name:'Synthetic Green Campaign',organisation:'Demo NGO A',goal:'Assess e-waste collection',currency:'EUR'});
        await submit(fields);
        if(await form(a,'saveEntry').count()===0) await a.getByRole('link',{name:/Synthetic Green Campaign/}).first().click();
        const id=await form(a,'saveEntry').first().locator('[name=campaign]').inputValue();
        assert.match(id,/^\d+$/);
        const detail=directory+'&campaign='+id;
        assert.equal(rows('SELECT COUNT(*) FROM lcc_test_surveys')[0][0],'0');
        console.log('Campaign created from global menu with zero surveys');
        await b.goto(directory);
        assert(!(await b.locator('body').innerText()).includes('Synthetic Green Campaign'));
        const otherForm=form(b,'createCampaign');
        await enter(otherForm,{name:'Independent NGO project',organisation:'Demo NGO B',goal:'Independent goal',currency:'PLN'});
        await submit(otherForm);
        await b.getByRole('heading',{name:'Independent NGO project'}).waitFor();
        assert.equal((await b.goto(detail)).status(),404);
        const guest=await browser.newPage();
        await guest.goto(directory);
        assert.match(guest.url(),/authentication/i);
        await guest.close();
        assert.equal((await observer.goto(directory)).status(),403);
        fields=form(a,'saveEntry').first();
        await enter(fields,{kind:'event',title:'Collection open day',owner_name:'Team A',start_date:'2026-11-05',due_date:'2026-11-06',event_time:'09:30',location:'Town hall',status:'planned',planned_cost:'100.50',actual_cost:'90.25',notes:'Venue confirmed'});
        await submit(fields);
        await a.getByText('Collection open day',{exact:true}).first().waitFor();
        fields=form(a,'saveEntry').first();
        await enter(fields,{kind:'task',title:'Print opening hours',owner_name:'Team B',due_date:'2026-11-04',status:'planned',planned_cost:'19.50'});
        await submit(fields);
        await a.getByText('Print opening hours',{exact:true}).first().waitFor();
        assert.equal(await a.locator('#budget dd').last().innerText(),'—','No overall balance while a cost is unknown');
        await a.reload();
        assert.equal(rows('SELECT COUNT(*) FROM lcc_test_lcc_entry')[0][0],'2','Refresh after posting must retain two entries');
        const task=rows("SELECT id FROM lcc_test_lcc_entry WHERE title='Print opening hours'")[0][0];
        await a.goto(detail+'&edit='+task);
        fields=form(a,'saveEntry').filter({has:a.locator('input[name=entry][value="'+task+'"]')});
        await enter(fields,{title:'Printed opening hours',status:'done',actual_cost:'18.75'});
        await submit(fields);
        await a.getByText('Printed opening hours',{exact:true}).first().waitFor();
        const body=(await a.locator('body').innerText()).replace(/[\u00a0\u202f]/g,' ');
        assert.match(body,/120[.,]00/); assert.match(body,/109[.,]00/);
        await a.goto(detail+'&month=2026-11');
        assert.equal(await a.locator('#month-title').innerText(),'November 2026');
        assert.equal(await a.locator('#calendar td a').filter({hasText:'Collection open day'}).count(),2,'Multi-day event appears on both dates');
        assert.equal(await a.locator('#calendar td a').filter({hasText:'Printed opening hours'}).count(),1,'Task appears on its deadline');
        const ordered=await a.locator('#agenda .lc-agenda > li').allInnerTexts();
        assert(ordered[0].includes('Printed opening hours') && ordered[1].includes('Collection open day'),'Agenda order uses task deadline and event date');
        console.log('Event and task persisted, task complete, budget 120.00 planned / 109.00 actual');
        async function expand(stage){
            const section=a.locator('#stage-'+stage);
            if(!(await section.evaluate(el=>el.open))) await section.locator('summary').click();
        }
        for(const stage of ['ex_ante','mid_term','ex_post']) {
            await expand(stage);
            fields=form(a,'saveStage',stage);
            await enter(fields,{stage_date:{ex_ante:'2026-10-01',mid_term:'2026-11-01',ex_post:'2026-12-01'}[stage],
                question:'Measure service use '+stage,indicator:'Visits per open day',baseline:'2',target:'3',source:'Site records',finding:'Observed '+stage,decision:'Review '+stage});
            await fields.locator('[name="criteria[]"][value=effectiveness]').check();
            await submit(fields);
            assert.equal(await form(a,'saveStage',stage).locator('[name=question]').inputValue(),'Measure service use '+stage);
        }
        const upgrading = Boolean(process.env.LCC_UPGRADE_FROM);
        const oldWithoutReport = upgrading && (await a.locator('a[href*="function=report"]').count() === 0);
        if (oldWithoutReport) {
            await install(admin,plugin,process.env.LCC_ARCHIVE,true);
            await a.goto(detail);
            assert((await a.locator('#agenda').innerText()).includes('Printed opening hours'));
            assert.equal(await form(a,'saveStage','ex_post').locator('[name=question]').inputValue(),'Measure service use ex_post');
            assert.equal(rows('SELECT count(*) FROM lcc_test_lcc_entry')[0][0],'2');
        }
        await a.setViewportSize({width:390,height:844});
        assert(await a.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),'Planner overflows horizontally on mobile');
        await a.setViewportSize({width:1200,height:900});
        console.log('All three evaluation stages retained their distinct evidence; mobile layout fits a 390 px viewport');
        const rpcContext=await browser.newContext();
        sessions.push(rpcContext);
        async function rpc(method,params){
            const r=await rpcContext.request.post(base+'/index.php/admin/remotecontrol',{data:{id:1,method,params}});
            assert.equal(r.status(),200);
            const data=await r.json();
            assert.equal(data.error,null);
            return data.result;
        }
        const key=await rpc('get_session_key',[process.env.LCC_LOGIN,process.env.LCC_PASSWORD]);
        assert.equal(typeof key,'string');
        const sid=await rpc('add_survey',[key,514017,'Synthetic permitted survey','en','G']);
        const hiddenSid=await rpc('add_survey',[key,514018,'Synthetic restricted survey','en','G']);
        assert.equal(Number(sid),514017); assert.equal(Number(hiddenSid),514018);
        fixture(sid);
        await a.goto(detail);
        const link=(stage)=>form(a,'linkSurvey',stage).filter({has:a.locator('select[name=survey_id]')});
        const selection=()=>link('mid_term').locator('select[name=survey_id]');
        await expand('mid_term');
        assert.equal(await selection().locator('option[value="'+hiddenSid+'"]').count(),0);
        await selection().selectOption(String(sid));
        await submit(link('mid_term'));
        assert.equal(await selection().inputValue(),String(sid));
        assert.equal(await form(a,'linkSurvey','ex_ante').locator('[name=survey_id]').inputValue(),'');
        fixture('revoke',sid);
        await a.goto(detail);
        assert.equal(await a.locator('a,option').filter({hasText:'Synthetic permitted survey'}).count(),0);
        assert.equal(await selection().count(),0);
        await expand('mid_term');
        await submit(form(a,'linkSurvey','mid_term').filter({has:a.locator('input[name=survey_id][value=""]')}));
        fixture(sid);
        await a.goto(detail);
        assert.equal(await selection().inputValue(),'');
        await expand('mid_term');
        await selection().selectOption(String(sid));
        await submit(link('mid_term'));
        const linkedSurvey=a.locator('#stage-mid_term .lc-survey a').first();
        const surveyUrl=new URL(await linkedSurvey.getAttribute('href'),base);
        assert.equal(surveyUrl.origin,new URL(base).origin);
        const overview=await a.request.get(surveyUrl.href);
        assert.equal(overview.status(),200,'The permitted linked survey opens in native administration');
        const result=await rpc('delete_survey',[key,sid]);
        assert.equal(result.status,'OK',JSON.stringify(result));
        await a.goto(detail);
        assert.equal(await form(a,'linkSurvey','mid_term').count(),0);
        assert.equal(rows("SELECT survey_id, question FROM lcc_test_lcc_stage WHERE stage='mid_term'")[0].join('|'),'NULL|Measure service use mid_term');
        assert((await a.locator('body').innerText()).includes('Printed opening hours'));
        assert.equal(rows('SELECT COUNT(*) FROM lcc_test_lcc_entry')[0][0],'2');
        assert.equal(rows("SELECT COUNT(*) FROM lcc_test_plugins WHERE name='LimeControlCampaigns' AND active=1")[0][0],'1');
        if(process.env.LCC_ELECTIONS_ZIP) assert.equal(rows("SELECT COUNT(*) FROM lcc_test_plugins WHERE name='LimeControlElectionPolls' AND active=1")[0][0],'1');
        console.log('Allowed survey linked, detached, reattached, deleted; budget, entries and stage evidence retained. Access boundaries verified.');
        await require('./metrics.cjs')({base, a, b, observer, id, detail, key, rpc, fixture, form, submit, enter, expand});
        const editionContext = {a,b,observer,directory,detail,enter,submit,form,rows,fixture,rpc,key};
        let editionId;
        if (upgrading && !oldWithoutReport) {
            await a.goto(detail);
            if (await a.locator('a[href*="function=editions"]').count()) {
                editionId = await require('./editions.cjs')(editionContext);
            }
            await install(admin,plugin,process.env.LCC_ARCHIVE,true);
            await a.goto(detail);
            await a.locator('a[href*="function=report"]').first().click();
            const stage = a.locator('tr[data-stage="ex_post"]');
            assert.equal(await stage.locator('[data-metric="survey"]').getAttribute('data-numerator'),'55');
            assert.equal(await stage.locator('[data-metric="register"]').getAttribute('data-numerator'),'39');
            assert.equal(await stage.locator('[data-metric="budget"]').getAttribute('data-actual'),'109.00');
        }
        if (!editionId) editionId = await require('./editions.cjs')(editionContext);
        await require('./series.cjs')({...editionContext, editionId});
        await rpc('release_session_key',[key]);
        for (const [language,title] of [['pl','Moje kampanie'],['de','Kampagnen']]){
            const localized=await actor('lcc_coord_a',process.env.LCC_STAFF_PASSWORD,language);
            await localized.goto(directory);
            assert.equal(await localized.locator('html').getAttribute('lang'),language,'Native login language must carry over into planner');
            assert((await localized.locator('body').innerText()).includes(title));
            await localized.goto(detail);
            await localized.locator('a[href*="function=report"]').first().click();
            assert.equal(await localized.locator('html').getAttribute('lang'),language);
            const post=localized.locator('tr[data-stage="ex_post"] td[data-metric="survey"]');
            assert.equal(await post.getAttribute('data-numerator'),'55');
            await localized.setViewportSize({width:320,height:740});
            assert(await localized.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Report overflow at 320 px in '+language);
            await localized.goto(directory+'&campaign='+editionId);
            await localized.locator('a[href*="function=editions"]').first().click();
            assert.equal(await localized.locator('html').getAttribute('lang'),language);
            assert(await localized.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Edition comparison overflow at 320 px in '+language);
            await localized.locator('#series-link').click();
            assert.equal(await localized.locator('html').getAttribute('lang'),language);
            assert(await localized.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Series report overflow at 320 px in '+language);
            const href = await localized.locator('#series-csv').getAttribute('href');
            const csv = await (await localized.request.get(new URL(href,base).href)).text();
            assert(csv.includes('2,60') || csv.includes('2,6;'), 'Localized CSV decimal');
            const pdfHref = await localized.locator('#series-pdf').getAttribute('href');
            const pdf = await localized.request.get(new URL(pdfHref,base).href);
            assert.equal(pdf.headers()['content-type'],'application/pdf');
            assert.equal((await pdf.body()).subarray(0,5).toString(),'%PDF-');
            console.log('Native planner, report and edition comparison in',language,'with verified mobile layout');
        }
    } finally {for(const context of sessions) await context.close(); await browser.close();}
}
run().catch(e=>{console.error(e);process.exitCode=1;});
