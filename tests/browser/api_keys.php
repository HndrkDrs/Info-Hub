<?php

declare(strict_types=1);

// API-Schluessel im Einstellungsdialog anlegen und widerrufen. Start: test_api_keys_browser.php
$scenario = <<<'JS'
const rows = () => $$('#v2ApiKeys [data-key-id]').map((row) => row.querySelector('.v2-api-key__name').textContent);
const serverKeys = async () => (await (await win().fetch('../api/endpoints.php?action=get_api_keys')).json()).keys;

await load();
(await module('settings')).open();
await until(() => /Noch kein/.test($('#v2ApiKeys').textContent), 'Liste geladen');

const name = () => $('#v2ApiKeyName');
name().value = 'Claude <b>';
name().dispatchEvent(new (win().KeyboardEvent)('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
await until(() => rows().length === 1, 'Schlüssel angelegt');
const token = $('#v2ApiKeyToken').value;
check('Neuer Schlüssel wird einmal angezeigt', /^ih_[\w-]{43}$/.test(token), true);
check('Name erscheint als Text, Eingabe ist geleert', [rows(), name().value], [['Claude <b>'], '']);
check('Adresse des Endpunkts', $('#v2McpEndpoint').value, win().location.origin + '/backend/mcp.php');
check('Endpunkt antwortet mit dem neuen Schlüssel', (await win().fetch($('#v2McpEndpoint').value, { method: 'POST', headers: { Authorization: 'Bearer ' + token }, body: '{"jsonrpc":"2.0","id":1,"method":"ping"}' })).status, 200);
check('Schlüssel ist gespeichert', (await serverKeys()).map((key) => key.hint), [token.slice(-4)]);

name().value = 'claude <B>';
$('[data-api-key-action="create"]').click();
await until(() => /gibt es schon/.test($('#v2ApiKeyError').textContent), 'Fehlermeldung');
check('Doppelter Name: Meldung, Eingabe bleibt, nichts angelegt', [name().value, rows().length], ['claude <B>', 1]);

(await module('settings')).close();
(await module('settings')).open();
await until(() => rows().length === 1, 'Liste neu geladen');
check('Nach erneutem Öffnen ist der Schlüssel nicht mehr sichtbar', $('#v2ApiKeyToken') === null, true);

const { mountApiKeys } = await win().eval(`import(new URL('../../assets/js/v2/api-keys.js', document.baseURI).href)`);
await mountApiKeys($('#v2ApiKeys'));
let asked = 0;
win().confirm = () => { asked++; return false; };
$('[data-api-key-action="revoke"]').click();
await sleep(200);
check('Abbrechen behält den Schlüssel, auch nach Neuaufbau nur eine Rückfrage', [(await serverKeys()).length, asked], [1, 1]);
win().confirm = () => true;
$('[data-api-key-action="revoke"]').click();
await until(() => rows().length === 0, 'Schlüssel entfernt');
check('Widerrufen entfernt den Schlüssel', await serverKeys(), []);
JS;
require __DIR__ . '/editor_harness.php';
