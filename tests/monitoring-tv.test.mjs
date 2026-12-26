import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../apps/core-web/assets/js/monitoring-tv.js', import.meta.url), 'utf8');

function setup() {
    const handlers = {};
    const status = {};
    const login = {};
    const grid = { replaceWith(next) { this.replacement = next; }, replaceChildren() { this.cleared = true; } };
    const nextGrid = {};
    const meta = {};
    const heading = {};
    const panel = { dataset: { refreshSeconds: '30' } };
    const document = {
        body: panel,
        getElementById(id) {
            return { 'tv-connection-alert': status, 'tv-login': login, 'tv-fullscreen': { addEventListener() {} } }[id];
        },
        querySelector(selector) {
            return { '.tv-meta': meta, '.tv-grid': grid, 'h1': heading, 'main': grid }[selector];
        },
    };
    const navigator = { onLine: true };
    let reply;
    let delay;
    runInNewContext(source, {
        document,
        navigator,
        window: { location: { href: '/admin/painel-monitoramento/1' }, addEventListener(name, fn) { handlers[name] = fn; } },
        setTimeout(_, ms) { delay = ms; },
        clearTimeout() {},
        AbortSignal,
        fetch: async () => {
            if (reply instanceof Error) {
                throw reply;
            }
            return reply;
        },
        DOMParser: class {
            parseFromString() {
                return {
                    body: { dataset: { theme: 'dark', refreshSeconds: '60' } },
                    title: 'Painel atualizado',
                    querySelector(selector) {
                        return {
                            '[data-tv-panel] .tv-grid': nextGrid,
                            '.tv-meta': { textContent: 'Atualizado às 10:00' },
                            'h1': { textContent: 'Painel atualizado' },
                        }[selector];
                    },
                };
            }
        },
    });
    return { handlers, status, login, grid, nextGrid, navigator, meta, getDelay: () => delay, replyWith(value) { reply = value; } };
}

test('marks stale data offline and refreshes the panel on reconnect', async () => {
    const app = setup();
    assert.equal(app.getDelay(), 30000);
    app.navigator.onLine = false;
    app.handlers.offline();
    assert.match(app.status.textContent, /desatualizados/);
    app.replyWith(new Error('network'));
    await app.handlers.online();
    assert.equal(app.grid.cleared, undefined);

    app.navigator.onLine = true;
    app.replyWith({ ok: true, status: 200, text: async () => 'panel' });
    await app.handlers.online();
    assert.equal(app.grid.replacement, app.nextGrid);
    assert.equal(app.meta.textContent, 'Atualizado às 10:00');
    assert.equal(app.status.hidden, true);
    assert.equal(app.getDelay(), 60000);
});

for (const [label, response, needsLogin] of [
    ['expired session redirect', { type: 'opaqueredirect' }, true],
    ['access revoked', { status: 403 }, true],
    ['disabled panel', { status: 404 }, false],
]) {
    test(`clears displayed data after ${label}`, async () => {
        const app = setup();
        app.replyWith(response);
        await app.handlers.online();
        assert.equal(app.grid.cleared, true);
        assert.equal(app.status.hidden, false);
        assert.equal(app.login.hidden, !needsLogin);

        app.replyWith({ ok: true, status: 200, text: async () => 'panel' });
        await app.handlers.online();
        assert.equal(app.grid.replacement, undefined);
    });
}
