import {testKeyring} from './browser-keyring.mjs';
// Run: node tests/browser-passivo-batch.mjs (PHP and Chrome/Chromium required).
// All database writes use fictitious data in a generated temporary directory.
import assert from 'node:assert/strict';
import {spawn, spawnSync} from 'node:child_process';
import {mkdtemp, mkdir, rm, writeFile} from 'node:fs/promises';
import {createServer} from 'node:net';
import {tmpdir} from 'node:os';
import {basename, dirname, join, resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import {launchBrowser} from './browser-contract-tabs.mjs';

const root = resolve(fileURLToPath(new URL('..', import.meta.url)));
const temporary = await mkdtemp(join(tmpdir(), 'gse-passivo-browser-'));
const sessions = join(temporary, 'sessions');
await mkdir(sessions);
const environment = {...process.env, GSE_KEYRING_PATH:await testKeyring(temporary), APP_ENV:'testing', APP_URL:'', APP_ALLOWED_HOSTS:'', FORCE_HTTPS:'false',
    DB_PATH:join(temporary,'fixture.sqlite'), LOG_PATH:join(temporary,'technical.log'),
    CERTIDAO_STORAGE_PATH:join(temporary,'certidoes'), CERTIDAO_MAIL_ENABLED:'false', MAIL_ENABLED:'false',
    LOGIN_DELAY_BASE_MS:'0', LOGIN_DELAY_MAX_MS:'0', TRUSTED_PROXIES:''};
const php = process.env.PHP_BINARY || 'php';
const fixture = (mode) => {
    const result = spawnSync(php, ['tests/fixtures/passivo-browser.php', mode], {cwd:root, env:environment, encoding:'utf8', windowsHide:true});
    if (result.status !== 0) throw new Error(result.error?.message || result.stderr || result.stdout || `PHP fixture exited with ${result.status}`);
    return JSON.parse(result.stdout);
};
let server, browser;
let checks = 0;
let serverErrors = '';
const check = (actual, expected, message) => { assert.deepEqual(actual, expected, message); checks++; };
try {
    const initial = fixture('seed');
    const portReservation = createServer();
    await new Promise(done => portReservation.listen(0, '127.0.0.1', done));
    const port = portReservation.address().port;
    await new Promise(done => portReservation.close(done));
    environment.APP_URL = `http://127.0.0.1:${port}`;
    server = spawn(php, ['-d', `session.save_path=${sessions}`, '-S', `127.0.0.1:${port}`, '-t', 'public', 'public/index.php'],
        {cwd:root, env:environment, windowsHide:true, stdio:['ignore','ignore','pipe']});
    server.stderr.on('data', chunk => {serverErrors += chunk;});
    const base = `http://127.0.0.1:${port}`;
    let ready = false;
    for (let attempt=0; attempt<100; attempt++) {
        try { if ((await fetch(base+'/login')).status === 200) {ready=true; break;} } catch {}
        await new Promise(done => setTimeout(done, 50));
    }
    if (!ready) throw new Error('Temporary PHP server unavailable: '+serverErrors);
    browser = await launchBrowser();
    const page = await browser.newPage();
    const viewport = (width,height) => page.command('Emulation.setDeviceMetricsOverride', {width,height,deviceScaleFactor:1,mobile:false});
    const go = async (path, selector) => {
        await page.navigate(base+path);
        await page.until(`location.href === ${JSON.stringify(base+path)} && document.readyState === 'complete' && document.querySelector(${JSON.stringify(selector)}) !== null`);
    };
    const selectionReady = () => page.until(`document.readyState === 'complete' && document.querySelector('[data-student-select-page]')?.hidden === false`);
    const archiveDestinationReady = (box) => page.until(`location.pathname === '/passivo' && location.search === ''
        && document.readyState === 'complete' && document.querySelector('#exportar-caixa')?.value === ${JSON.stringify(box)}`);
    const fill = async (selector, text) => {
        await page.click(selector);
        await page.command('Input.insertText', {text});
    };
    const ids = () => page.evaluate(`[...new FormData(document.querySelector('[data-student-archive-selection]')).getAll('alunos[]')].sort((a,b)=>Number(a)-Number(b))`);
    const noOverflow = async () => check(await page.evaluate('document.documentElement.scrollWidth <= innerWidth'), true, 'Page fits viewport');
    const shot = async (name) => {
        if (!process.env.GSE_BROWSER_EVIDENCE_DIR) return;
        await mkdir(process.env.GSE_BROWSER_EVIDENCE_DIR, {recursive:true});
        const {data} = await page.command('Page.captureScreenshot', {format:'png', captureBeyondViewport:false});
        await writeFile(join(process.env.GSE_BROWSER_EVIDENCE_DIR, name+'.png'), Buffer.from(data,'base64'));
    };
    await viewport(1366,768);
    await go('/login', '#email');
    await fill('#email', 'browser@example.test');
    await fill('#senha', 'Teste ficticio seguro 2026');
    await page.click('.btn-login');
    await page.until(`location.pathname === '/dashboard'`);

    await go('/aluno/perfil/1', '.contato-numero');
    check(await page.evaluate(`({numbers:[...document.querySelectorAll('.contato-numero')].map(e=>e.textContent.trim()),links:[...document.querySelectorAll('.btn-whatsapp-full')].map(e=>e.href)})`),
        {numbers:['(67) 99999-0001','(67) 99999-0002'],links:['https://wa.me/5567999990001','https://wa.me/5567999990002']},
        'Formatted historical contacts remain visible and call links contain only canonical digits');

    // The synthetic tab fixture also runs against the authenticated PHP application.
    const noteState = () => page.evaluate(`[...document.querySelectorAll('[role="tabpanel"]')].map(panel=>({id:panel.id,hidden:panel.hidden,visible:panel.getBoundingClientRect().height>0}))`);
    const noteSelected = id => [1,2,3].map(number=>({id:`folha-${number}`,hidden:number!==id,visible:number===id}));
    await go('/contrato/detalhes/1', '[data-contract-tabs]');
    await page.until(`document.querySelectorAll('[role="tabpanel"]').length===3`);
    check(await noteState(), noteSelected(1), 'Authenticated request starts with three notes and the first selected');
    for (const width of [1366,390,320]) {
        await viewport(width,832);
        check(await page.evaluate(`(() => {
            const note = document.getElementById('folha-1');
            const actions = note.querySelector('.contract-note-toolbar');
            const billing = note.querySelector('.contract-billing-inline');
            const toolbar = actions.getBoundingClientRect();
            const section = billing.getBoundingClientRect();
            return section.top >= toolbar.bottom && Array.from(actions.querySelectorAll('a,button')).every(action => {
                const rect = action.getBoundingClientRect();
                return rect.height >= 44 && rect.left >= toolbar.left && rect.right <= toolbar.right + 1;
            });
        })()`), true, `Note actions fit above the billing form at ${width}px`);
        if (process.env.GSE_BROWSER_EVIDENCE_DIR) {
            await page.evaluate(`document.querySelector('#folha-1 .contract-note-heading').scrollIntoView({block:'start'})`);
            await shot(`contrato-acoes-nota-${width}`);
        }
    }
    await viewport(1366,768);
    for (const id of [2,3]) {
        await page.click(`[data-contract-tabs] a[href="#folha-${id}"]`);
        await page.until(`location.hash==='#folha-${id}' && !document.getElementById('folha-${id}').hidden`);
        for (const operation of ['add-product','billing-note']) {
            await page.click(`#folha-${id} a[href="#${operation}-${id}"]`);
            await page.until(`location.hash==='#${operation}-${id}' && document.getElementById('${operation}-${id}').open && document.activeElement.closest('details')?.id==='${operation}-${id}'`);
            check(await noteState(), noteSelected(id), 'Authenticated form keeps its corresponding note visible');
            check(await page.evaluate(`document.getElementById('${operation}-${id}').getBoundingClientRect().height>0`), true, 'Authenticated form is visible');
            await shot(`contrato-nota-${id}-${operation}-1366`);
        }
    }
    await page.click('#folha-3 a[href="#add-product-3"]');
    await page.until(`location.hash==='#add-product-3'`);
    const historyLength = await page.evaluate('history.length');
    await page.click('[data-close-details="add-product-3"]');
    check(await page.evaluate(`document.getElementById('add-product-3').open`), false, 'Authenticated close collapses the product form');
    check(await page.evaluate('location.hash'), '#folha-3', 'Authenticated close replaces the form hash with its note');
    check(await page.evaluate('history.length'), historyLength, 'Authenticated close replaces the history entry');
    check(await page.evaluate('document.activeElement.getAttribute("href")'), '#add-product-3', 'Authenticated close returns focus to the product opener');
    await page.click('#folha-3 a[href="#add-product-3"]');
    await page.until(`document.getElementById('add-product-3').open`);
    check(await noteState(), noteSelected(3), 'Authenticated product form reopens on note three');
    await go('/contrato/detalhes/1#add-product-2', '#add-product-2');
    await page.until(`document.getElementById('add-product-2').open && !document.getElementById('folha-2').hidden`);
    check(await noteState(), noteSelected(2), 'Authenticated direct form URL selects note two');
    await page.evaluate(`location.hash='#%E0%A4%A'`);
    await page.until(`location.hash==='#%E0%A4%A'`);
    check(await noteState(), noteSelected(2), 'Authenticated malformed fragment retains its note');
    await page.evaluate(`location.hash='#missing'`);
    await page.until(`location.hash==='#missing'`);
    check(await noteState(), noteSelected(2), 'Authenticated unknown fragment retains its note');
    await page.click('[data-contract-tabs] a[href="#folha-3"]');
    await page.until(`location.hash==='#folha-3'`);
    await page.click('#folha-3 a[href="#add-product-3"]');
    await page.until(`location.hash==='#add-product-3'`);
    await page.click('[data-contract-tabs] a[href="#folha-2"]');
    await page.until(`location.hash==='#folha-2'`);
    await page.evaluate('history.back()');
    await page.until(`location.hash==='#add-product-3' && !document.getElementById('folha-3').hidden`);
    check(await noteState(), noteSelected(3), 'Authenticated history back restores the internal form and note');
    await page.evaluate('history.forward()');
    await page.until(`location.hash==='#folha-2' && !document.getElementById('folha-2').hidden`);
    check(await noteState(), noteSelected(2), 'Authenticated history forward restores note two');
    await page.click('[data-contract-tabs] a[href="#folha-3"]', 2);
    check(await noteState(), noteSelected(2), 'Authenticated Ctrl click keeps the current note');
    await page.evaluate(`document.querySelector('[role="tab"][aria-selected="true"]').focus()`);
    for (const [key,id] of [['ArrowRight',3],['Home',1],['End',3],['ArrowLeft',2]]) {
        await page.command('Input.dispatchKeyEvent', {type:'keyDown',key,code:key});
        await page.command('Input.dispatchKeyEvent', {type:'keyUp',key,code:key});
        await page.until(`location.hash==='#folha-${id}' && !document.getElementById('folha-${id}').hidden`);
        check(await noteState(), noteSelected(id), 'Authenticated keyboard selects the note');
        check(await page.evaluate('document.activeElement.getAttribute("aria-selected")'), 'true', 'Authenticated keyboard keeps focus on the selected tab');
    }
    await page.command('Page.printToPDF', {printBackground:true});
    check(await noteState(), noteSelected(2), 'Authenticated browser printing restores the selected note');
    await go('/contrato/imprimir/1?folha=2', '.print-toolbar');
    check(await page.evaluate(`document.querySelector('.print-toolbar a').getAttribute('href').endsWith('#folha-2')`), true, 'Authenticated single-note print returns to its selected note');
    await page.click('.print-toolbar a');
    await page.until(`location.pathname==='/contrato/detalhes/1' && location.hash==='#folha-2' && document.readyState==='complete' && document.querySelectorAll('[role="tabpanel"]').length===3 && !document.getElementById('folha-2').hidden`);
    check(await noteState(), noteSelected(2), 'Authenticated print return displays note two');

    await go('/aluno', '[data-student-archive-selection]');
    check(await page.evaluate(`document.querySelector('[data-student-selection-submit]').disabled`), true, 'Empty selection cannot submit');
    await page.click('[data-student-selection-id][value="1"]');
    check(await ids(), ['1'], 'First student selected');
    await shot('passivo-lote-selecao-1366');
    await page.click('.pagination button[aria-label="Página 3"]');
    await page.until(`location.search === '' && document.querySelector('.pagination button[aria-current="page"]')?.textContent.trim() === '3' && document.querySelector('[data-student-selection-id][value="31"]') !== null`);
    await page.until(`document.readyState === 'complete' && !document.querySelector('[data-student-select-page]').hidden`);
    await page.click('[data-student-selection-id][value="31"]');
    await shot('passivo-lote-pagina-2-1366');
    check(await ids(), ['1','31'], 'Selections on different pages submit once each');
    await fill('#q', 'Aluno ficticio 03');
    await page.click('.student-filters button[type="submit"]');
    await page.until(`location.search === '' && document.querySelector('#q')?.value === 'Aluno ficticio 03' && document.querySelector('[data-student-preview-name]')?.textContent.includes('Aluno ficticio 03')`);
    await selectionReady();
    check(await ids(), ['1','31'], 'Filter preserves selected students outside page');
    check(await page.evaluate(`document.querySelector('[data-student-selection-summary]').textContent.includes('2 fora desta página')`), true, 'Off-page selection count visible');
    await noOverflow();
    await page.click('[data-student-selection-submit]');
    await page.until(`location.pathname === '/aluno/arquivar-lote' && document.querySelector('[data-archive-batch-box]') !== null`);
    await page.until(`document.readyState === 'complete' && document.querySelector('#archive-batch-new-box').disabled`);
    check(await page.evaluate(`document.querySelectorAll('.passivo-batch-table tbody tr').length`), 2, 'Both selected students reach box choice');
    check(await page.evaluate(`[...document.querySelector('#archive-batch-existing-box').options].map(o=>o.value)`), ['','2','10'], 'Boxes in ascending numeric order');
    check(await page.evaluate(`document.querySelector('#archive-batch-new-box').disabled`), true, 'Unchosen box field excluded');
    await page.click('#archive-batch-existing-box');
    await page.command('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowDown',code:'ArrowDown',windowsVirtualKeyCode:40});
    await page.command('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
    await page.until(`document.querySelector('#archive-batch-existing-box').value === '2'`);
    await page.click('[data-archive-batch-box] button[type="submit"]');
    await page.until(`document.querySelector('.passivo-batch-confirm-form') !== null`);
    await page.until(`document.readyState === 'complete'`);
    check(await page.evaluate(`[...document.querySelectorAll('.passivo-preview tbody tr td:first-child')].map(n=>n.textContent.trim())`), ['16','17'], 'Numbering follows highest position including inactive folders');
    check(fixture('inspect'), initial, 'Preview writes nothing');
    await page.evaluate(`document.querySelector('#batch-preview-title').scrollIntoView({block:'start'})`);
    await shot('passivo-lote-previa-1366');
    await viewport(390,844);
    await noOverflow();
    await page.click('.passivo-batch-confirm-form input[name="confirmar"]');
    await shot('passivo-lote-previa-390');
    await page.click('.passivo-batch-confirm-form button[type="submit"]');
    await archiveDestinationReady('2');
    check(await page.evaluate(`({search:location.search,caixa:document.querySelector('#exportar-caixa')?.value})`), {search:'',caixa:'2'}, 'Success opens the destination box with a clean address');
    const firstResult = fixture('inspect');
    check(firstResult.passivo.slice(-2).map(p=>[p.aluno_origem_id,p.caixa,p.numero]), [[1,'2','16'],[31,'2','17']], 'Correct origins and folders persisted');
    check(firstResult.alunos.filter(a=>[1,31].includes(a.id)).map(a=>a.ativo), [0,0], 'Active students inactivated');
    check(firstResult.dvas, initial.dvas, 'Full DVA history unchanged');
    await page.navigate(base+'/aluno?ativo=todos');
    await page.until(`location.pathname === '/aluno' && location.search === '' && document.readyState === 'complete' && document.querySelector('[data-student-archive-selection]') !== null && document.querySelector('#ativo')?.value === 'todos'`);
    check(await ids(), [], 'Success clears selection');
    check(await page.evaluate(`document.querySelector('[data-student-selection-id][value="1"]').disabled`), true, 'Already archived student cannot be selected');
    await page.click('[data-student-selection-id][value="2"]');
    await page.navigate(base+'/aluno?ativo=todos&page=3');
    await page.until(`location.pathname === '/aluno' && location.search === '' && document.readyState === 'complete' && document.querySelector('.pagination button[aria-current="page"]')?.textContent.trim() === '3'`);
    check(await page.evaluate(`document.querySelector('[data-student-selection-id][value="32"]').disabled`), true, 'Previously archived inactive student disabled');
    await page.click('[data-student-selection-id][value="33"]');
    check(await ids(), ['2','33'], 'Active and inactive selection across pages');
    await noOverflow();
    await shot('passivo-lote-selecao-390');
    await page.click('[data-student-selection-submit]');
    await page.until(`location.pathname === '/aluno/arquivar-lote'`);
    await page.until(`document.readyState === 'complete' && document.querySelector('#archive-batch-new-box')?.disabled`);
    await page.click('#archive-batch-box-mode');
    await page.command('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowDown',code:'ArrowDown',windowsVirtualKeyCode:40});
    await page.command('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
    await page.until(`document.querySelector('#archive-batch-box-mode').value === 'nova'`);
    check(await page.evaluate(`document.querySelector('#archive-batch-existing-box').disabled && document.querySelector('#archive-batch-new-box').required`), true, 'New box enables only its input');
    await fill('#archive-batch-new-box', '25');
    await noOverflow();
    await page.click('[data-archive-batch-box] button[type="submit"]');
    await page.until(`document.querySelector('.passivo-batch-confirm-form') !== null`);
    await page.until(`document.readyState === 'complete'`);
    check(await page.evaluate(`[...document.querySelectorAll('.passivo-preview tbody tr td:first-child')].map(n=>n.textContent.trim())`), ['18','19'], 'New box continues after the previous box');
    await page.click('.passivo-batch-confirm-form input[name="confirmar"]');
    await page.click('.passivo-batch-confirm-form button[type="submit"]');
    await archiveDestinationReady('25');
    const finalResult = fixture('inspect');
    check(finalResult.passivo.slice(-2).map(p=>[p.aluno_origem_id,p.caixa,p.numero]), [[2,'25','18'],[33,'25','19']], 'New box persists both origins with continuing numbers');
    check(finalResult.alunos.find(a=>a.id===33), initial.alunos.find(a=>a.id===33), 'Existing inactivation metadata preserved');
    check(finalResult.dvas, initial.dvas, 'DVAs unchanged after both batches');
    await go('/aluno', '[data-student-archive-selection]');
    check(await ids(), [], 'Success clears selection after creating a box');
    await page.click('[data-student-select-page]');
    check((await ids()).length, 15, 'Select current page');
    await page.click('[data-student-select-page]');
    check(await ids(), [], 'Unselect current page');
    await page.click('[data-student-selection-id][value="3"]');
    await page.click('[data-student-clear-selection]');
    check(await ids(), [], 'Clear selection');

    await viewport(1366,768);
    await go('/estoque','a[href$="/estoque/cadastrar"]');
    await page.click('a[href$="/estoque/cadastrar"]');
    await page.until(`location.pathname === '/estoque/cadastrar' && document.querySelector('[data-stock-add]')?.hidden === false`);
    await page.evaluate(`document.querySelector('[name="fornecedor"]').selectedIndex = 1`);
    const registrationField = (index, field) => `input[name="produtos[${index}][${field}]"]`;
    await fill(registrationField(0,'nome'),'Produto removido');
    await fill(registrationField(0,'preco'),'12,50');
    await viewport(390,844);
    await page.until('matchMedia("(max-width: 520px)").matches');
    await page.click('[data-stock-add]');
    await page.click('[data-stock-add]');
    check(await page.evaluate('document.activeElement.name'), 'produtos[2][nome]', 'Adding a product focuses its name');
    await page.command('Input.insertText', {text:'Produto cadastrado em lote'});
    await fill(registrationField(2,'preco'),'3,40');
    await page.click('[aria-label="Remover produto 2"]');
    check(await page.evaluate(`document.querySelector('input[name="produtos[1][nome]"]').value`),
        'Produto cadastrado em lote', 'Removing a row preserves and renumbers the following product');
    await noOverflow();
    await shot('estoque-cadastro-lote-390');
    await page.click('.stock-action-form button[type="submit"]');
    await page.until(`location.pathname.startsWith('/estoque/fornecedor/') && document.body.textContent.includes('Produto removido')
        && document.body.textContent.includes('Produto cadastrado em lote') && document.body.textContent.includes('R$ 3,40')`);
    const supplierId = await page.evaluate('location.pathname.split("/").pop()');
    await viewport(390,844);
    await page.until('matchMedia("(max-width: 700px)").matches');
    await noOverflow();
    await shot('estoque-fornecedor-390');
    await viewport(1366,768);
    await page.until('matchMedia("(min-width: 960px)").matches');
    await go('/contrato/criar', '[data-contract-builder]');
    const builderSheet = index => `[data-contract-sheets] > [data-contract-sheet]:nth-child(${index+1})`;
    const builderProduct = (sheet,index) => `${builderSheet(sheet)} [data-contract-products] > [data-contract-product]:nth-child(${index+1})`;
    const fillProduct = async (selector,name,unit) => {
        for (const [field,value] of [['quantidade','1'],['preco','2,00']]) await fill(`${selector} input[name$="[${field}]"]`,value);
        return page.evaluate(`(() => {
            const select = document.querySelector(${JSON.stringify(selector+' select')});
            const option = [...select.options].find(option => option.dataset.name === ${JSON.stringify(name)} && option.dataset.unit === ${JSON.stringify(unit)});
            select.value = option.value;
            select.dispatchEvent(new Event('input',{bubbles:true}));
            select.dispatchEvent(new Event('change',{bubbles:true}));
            return option.value;
        })()`);
    };
    await fill('#titulo','Pedido criado no navegador');
    await fill('#valor','1000,00');
    await page.evaluate(`(() => {
        const supplier = document.getElementById('fornecedor');
        supplier.value = ${JSON.stringify(supplierId)};
        supplier.dispatchEvent(new Event('change', {bubbles:true}));
    })()`);
    await page.click('[data-pedido-next]');
    check(await page.evaluate(`document.querySelector('[data-pedido-step="1"]').hidden`),false,'Authenticated order opens the product step after its data');
    await fillProduct(builderProduct(0,0),'Produto removido','UN');
    await page.click(`${builderSheet(0)} [data-add-product]`);
    const removedNoteCatalog = await fillProduct(builderProduct(0,1),'Nota removida','K');
    await page.click('[data-add-sheet]');
    check(await page.evaluate(`document.querySelector('${builderProduct(1,0)} select').value`), '', 'Authenticated cloned note resets the selected product');
    const litersCatalog = await fillProduct(builderProduct(1,0),'Produto em litros','Litros');
    await page.click('[data-add-sheet]');
    const unitsCatalog = await fillProduct(builderProduct(2,0),'Produto em unidades','UN');
    await page.click(`${builderProduct(0,0)} [data-remove-product]`);
    check(await page.evaluate(`document.querySelector('${builderProduct(0,0)} select').value`), removedNoteCatalog, 'Authenticated product removal preserves the surviving product');
    await page.click(`${builderSheet(0)} [data-remove-sheet]`);
    check(await page.evaluate(`document.querySelector('${builderProduct(0,0)} select').value`), litersCatalog, 'Authenticated note removal preserves the surviving product');
    await page.click('[data-add-sheet]');
    const kilosCatalog = await fillProduct(builderProduct(2,0),'Produto em quilos','K');
    const submittedEntries = await page.evaluate(`[...new FormData(document.querySelector('[data-contract-builder]').closest('form'))]`);
    check(new Set(submittedEntries.map(([name])=>name)).size, submittedEntries.length, 'Authenticated creation sends unique field names');
    check(submittedEntries.filter(([name])=>name.endsWith('[catalogo]')), [
        ['folhas[0][produtos][0][catalogo]',litersCatalog],
        ['folhas[1][produtos][0][catalogo]',unitsCatalog],
        ['folhas[2][produtos][0][catalogo]',kilosCatalog],
    ], 'Authenticated creation reindexes removed notes and products before submission');
    await page.click('[data-pedido-next]');
    check(await page.evaluate(`document.querySelector('[data-pedido-step="2"]').hidden`),false,'Authenticated order offers a final review before saving');
    await page.click('[data-contract-create-submit]');
    await page.until(`location.pathname==='/contrato/detalhes/2' && document.querySelectorAll('[role="tabpanel"]').length===3`);
    check(await page.evaluate(`[...document.querySelectorAll('[role="tabpanel"] .contract-unit-badge')].map(unit=>unit.textContent.trim())`), ['Litros','UN','K'], 'Authenticated PHP creation persists the three submitted product units');
    const receiveLink = await page.evaluate(`document.querySelector('[role="tabpanel"]:not([hidden]) a[href*="/contrato/recebimento/"]').href`);
    await page.navigate(receiveLink);
    await page.until(`location.href === ${JSON.stringify(receiveLink)} && document.querySelector('#note-receipt-form') !== null`);
    await page.click('#note-receipt-form button.btn-primary');
    await page.until(`document.querySelector('#confirm-note-receipt') !== null`);
    await page.click('#confirm-note-receipt [value="confirmar"]');
    await page.until(`location.pathname === '/contrato/detalhes/2' && document.body.textContent.includes('Recebimento registrado')`);
    await go('/estoque/produto/'+litersCatalog,'#catalog-history-title');
    check(await page.evaluate(`document.querySelector('#historico a[href*="/contrato/detalhes/2#folha-"]')?.textContent.includes('Nota 1')`),true,'Receiving records the source note in the product history');
    await shot('contrato-cadastro-tres-notas-1366');
    await go('/contrato','[data-order-archive-selection]');
    const archiveSubmit = '[data-order-archive-selection] button[type="submit"]';
    const selectedOrders = () => page.evaluate(`[...document.querySelectorAll('[data-order-selection-id]:checked')].map(input => input.dataset.orderSelectionId)`);
    check(await page.evaluate(`document.querySelector('${archiveSubmit}').disabled`), true, 'Order archive requires a selection');
    await page.click('[data-order-select-page]');
    check(await selectedOrders(), ['2','1'], 'Mark all selects both orders on the current page');
    await page.click('[data-order-clear-selection]');
    check(await selectedOrders(), [], 'Clear removes the selections');
    await viewport(390,844);
    await page.until('matchMedia("(max-width: 700px)").matches');
    await noOverflow();
    await page.click('[data-order-selection-id="1"]');
    await page.click('[data-order-selection-id="2"]');
    await shot('pedidos-arquivar-390');
    await page.evaluate(`window.confirm = message => { window.archiveConfirmation = message; return false; }`);
    await page.click(archiveSubmit);
    check(await page.evaluate('window.archiveConfirmation'), 'Arquivar os pedidos selecionados?', 'Archiving asks for confirmation');
    check(await selectedOrders(), ['2','1'], 'Cancel preserves the selected orders');
    const archiveOrigin = await page.evaluate('performance.timeOrigin');
    await page.evaluate('window.confirm = () => true');
    await page.click(archiveSubmit);
    await page.until(`performance.timeOrigin !== ${archiveOrigin} && location.pathname === '/contrato' && document.readyState === 'complete'
        && document.body.textContent.includes('2 pedidos arquivados.')`);
    check(await page.evaluate(`document.querySelector('[data-order-selection-id]') === null`), true, 'Archived orders leave the active list');
    await page.evaluate(`document.querySelector('#situacao').value = 'arquivados'`);
    await page.click('.contract-list-filters button');
    await page.until(`document.querySelector('#contract-list-title')?.textContent === 'Pedidos Arquivados'
        && document.querySelector('[data-order-select-page]')?.hidden === false`);
    check(await page.evaluate(`location.search`), '', 'Archived filter keeps the list URL clean');
    await page.click('[data-order-selection-id="2"]');
    const restoreOrigin = await page.evaluate('performance.timeOrigin');
    await page.evaluate('window.confirm = () => true');
    await page.click(archiveSubmit);
    await page.until(`performance.timeOrigin !== ${restoreOrigin} && document.readyState === 'complete'
        && document.body.textContent.includes('Pedido restaurado.') && document.querySelector('#situacao')?.value === 'arquivados'`);
    check(await page.evaluate(`[...document.querySelectorAll('[data-order-selection-id]')].map(input=>input.dataset.orderSelectionId)`),
        ['1'], 'Restoring one order leaves the other archived');
    await viewport(1366,768);
    await go('/certidao/configurar', '.cert-config-item');
    await page.click('.cert-config-item > summary');
    await page.until(`document.querySelector('dialog.cert-config-dialog')?.open`);
    check(await page.evaluate(`document.activeElement.name`), 'nome', 'Catalog modal focuses its name field');
    check(await page.evaluate(`(()=>{const form=document.querySelector('dialog[open] form');return ['_csrf_token','tipo','id','revisao','ativo'].every(name=>new FormData(form).has(name));})()`), true, 'Catalog modal keeps CSRF, identity, revision and state in its submitted payload');
    await page.command('Input.dispatchKeyEvent', {type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
    await page.command('Input.dispatchKeyEvent', {type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
    await page.until(`!document.querySelector('dialog.cert-config-dialog').open`);
    check(await page.evaluate(`document.activeElement.matches('.cert-config-item > summary')`), true, 'Catalog modal returns keyboard focus after Escape');
    await page.click('.cert-config-item > summary');
    await page.until(`document.querySelector('dialog.cert-config-dialog').open`);
    await page.click('dialog[open] [data-cert-option-cancel]');
    await page.until(`!document.querySelector('dialog.cert-config-dialog').open`);
    check(await page.evaluate(`document.activeElement.matches('.cert-config-item > summary')`), true, 'Catalog cancel closes the modal and restores its opener');
    await page.command('Emulation.setScriptExecutionDisabled', {value:true});
    await go('/certidao/configurar', 'div[data-cert-option-dialog]');
    await page.click('.cert-config-item > summary');
    check(await page.evaluate(`document.querySelector('div[data-cert-option-dialog] input[name="nome"]').getBoundingClientRect().height>0`), true, 'Catalog form remains available inline without JavaScript');
    await page.command('Emulation.setScriptExecutionDisabled', {value:false});
    await go('/dashboard', '.sidebar-profile-link');
    const replace = async (selector, text) => {
        await page.click(selector);
        await page.command('Input.dispatchKeyEvent', {type:'keyDown',key:'a',code:'KeyA',windowsVirtualKeyCode:65,modifiers:2});
        await page.command('Input.dispatchKeyEvent', {type:'keyUp',key:'a',code:'KeyA',windowsVirtualKeyCode:65,modifiers:2});
        await page.command('Input.insertText', {text});
    };
    await go('/backup', '#backup-create-form');
    check(await page.evaluate(`document.querySelector('.sidebar-link[href="${base}/backup"]').getAttribute('aria-current')`), 'page', 'Administrator backup menu identifies the current page');
    for (const [width,height] of [[1366,768],[1920,1080],[390,844]]) {
        await viewport(width,height);
        await page.evaluate('document.fonts.ready.then(()=>true)');
        await noOverflow();
        await page.evaluate(`document.querySelector('#backup-senha-atual').focus()`);
        check(await page.evaluate(`getComputedStyle(document.activeElement).outlineWidth !== '0px' || getComputedStyle(document.activeElement).boxShadow !== 'none'`), true, 'Backup confirmation has visible keyboard focus');
        await shot(`backup-administrador-${width}`);
    }
    await viewport(1366,768);
    await replace('#backup-senha-atual', 'Senha ficticia incorreta backup 2026');
    await page.click('#backup-create-form button[type="submit"]');
    await page.until(`document.querySelector('[role="alert"]')!==null && document.readyState==='complete'`);
    check(await page.evaluate(`document.querySelector('#backup-senha-atual').value`), '', 'Backup failure clears the password');
    check(await page.evaluate(`document.body.textContent.includes('Senha ficticia incorreta backup 2026')`), false, 'Backup failure does not disclose the password');
    await replace('#backup-senha-atual', 'Teste ficticio seguro 2026');
    await page.click('#backup-create-form button[type="submit"]');
    await page.until(`location.pathname==='/backup' && document.querySelector('a[href*="/backup/baixar/"]')!==null && document.readyState==='complete'`);
    check(await page.evaluate(`document.querySelectorAll('a[href*="/backup/baixar/"]').length`), 1, 'Administrator creates one downloadable snapshot');
    await noOverflow();
    await shot('backup-criado-1366');
    await go('/dashboard', '.sidebar-profile-link');
    for (const [role, email] of [['admin','browser@example.test'],['employee','employee@example.test']]) {
        if (role==='employee') {
            await go('/login', '#email');
            await fill('#email', email);
            await fill('#senha', 'Teste ficticio seguro 2026');
            await page.click('.btn-login');
            await page.until(`location.pathname==='/dashboard' && document.readyState==='complete'`);
            check(await page.evaluate(`document.querySelector('a[href="${base}/backup"]')===null`), true, 'Employee menu does not offer administrative backups');
            await go('/backup', '.error-code');
            check(await page.evaluate(`document.querySelector('.error-code').textContent.trim()`), '403', 'Employee cannot open the administrator backup page directly');
            await go('/dashboard', '.sidebar-profile-link');
        }
        await page.evaluate(`document.querySelector('.sidebar-profile-link').focus()`);
        check(await page.evaluate(`getComputedStyle(document.activeElement).outlineWidth !== '0px'`), true, `${role}: profile link has a visible keyboard focus`);
        await page.command('Input.dispatchKeyEvent', {type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
        await page.command('Input.dispatchKeyEvent', {type:'keyUp',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
        await page.until(`location.pathname==='/usuario/perfil' && document.querySelector('#perfil-nome')!==null && document.readyState==='complete'`);
        check(await page.evaluate(`document.querySelector('#perfil-email').value`), email, `${role}: own profile opens from the sidebar using Enter`);
        await replace('#perfil-senha-atual', 'senha incorreta');
        await page.click('form.usuario-form button[type="submit"]');
        await page.until(`document.querySelector('[role="alert"]')!==null && document.readyState==='complete'`);
        check(await page.evaluate(`document.querySelector('#perfil-senha-atual').value`), '', `${role}: failed confirmation never redisplays the password`);
        check(await page.evaluate(`document.body.textContent.includes('senha incorreta')`), false, `${role}: failed confirmation keeps the password out of messages`);
        const updatedName=`Perfil fictício ${role}`;
        await replace('#perfil-nome', updatedName);
        await replace('#perfil-senha-atual', 'Teste ficticio seguro 2026');
        await page.click('form.usuario-form button[type="submit"]');
        await page.until(`document.querySelector('.sidebar-profile-link')?.textContent.trim()===${JSON.stringify(updatedName)} && document.readyState==='complete'`);
        check(await page.evaluate(`document.querySelector('#perfil-nome').value`), updatedName, `${role}: name change persists and refreshes the session`);
        await shot(`perfil-${role}-1366`);
        await replace('#perfil-email', `updated-${role}@example.test`);
        await replace('#perfil-senha-atual', 'Teste ficticio seguro 2026');
        await page.click('form.usuario-form button[type="submit"]');
        await page.until(`location.pathname==='/login' && document.querySelector('#email')!==null && document.readyState==='complete'`);
        check(await page.evaluate('location.pathname'), '/login', `${role}: email change revokes the authenticated session`);
        await page.navigate(base+'/usuario/perfil');
        await page.until(`location.pathname==='/login' && document.readyState==='complete'`);
        check(await page.evaluate('location.pathname'), '/login', `${role}: the revoked session cannot reopen the profile`);
    }
    check(browser.errors, [], 'No JavaScript exceptions');
    check(/PHP (?:Warning|Fatal error|Parse error)/.test(serverErrors), false, 'No PHP runtime warnings');
    console.log(`Browser authenticated contracts and passive batch: ${checks} checks passed (fictitious database, desktop and mobile).`);
} finally {
    await browser?.cleanup();
    if (server && server.exitCode === null) {
        server.kill();
        await new Promise(done => {server.once('exit', done); setTimeout(done,2000);});
    }
    if (dirname(resolve(temporary)) !== resolve(tmpdir()) || !basename(temporary).startsWith('gse-passivo-browser-')) throw new Error('Unsafe fixture cleanup path');
    await rm(temporary, {recursive:true,force:true,maxRetries:5,retryDelay:200});
}
