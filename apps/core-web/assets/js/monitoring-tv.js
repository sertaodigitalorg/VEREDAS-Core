const panel = document.body;
const status = document.getElementById('tv-connection-alert');
const fullscreen = document.getElementById('tv-fullscreen');
const login = document.getElementById('tv-login');
const refreshDelay = seconds => Math.min(300, Math.max(15, Number(seconds) || 30)) * 1000;
let timer;
let refreshing = false;
let stopped = false;

function showStatus(message, showLogin = false) {
    status.textContent = message;
    status.hidden = !message;
    login.hidden = !showLogin;
}

function stop(message, showLogin = false) {
    stopped = true;
    document.querySelector('main').replaceChildren();
    showStatus(message, showLogin);
}

async function refresh() {
    if (stopped || refreshing) {
        return;
    }

    clearTimeout(timer);
    refreshing = true;
    try {
        const response = await fetch(window.location.href, {
            cache: 'no-store',
            credentials: 'same-origin',
            redirect: 'manual',
            signal: AbortSignal.timeout(10000),
        });
        if (response.type === 'opaqueredirect' || [401, 403].includes(response.status)) {
            stop('Sessão encerrada ou acesso revogado. Entre novamente para abrir o painel.', true);
            return;
        }
        if (response.status === 404) {
            stop('Este painel não está mais disponível.');
            return;
        }
        if (!response.ok) {
            throw new Error('Falha ao atualizar painel');
        }

        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const nextGrid = page.querySelector('[data-tv-panel] .tv-grid');
        const nextMeta = page.querySelector('.tv-meta');
        const nextTitle = page.querySelector('h1');
        if (!nextGrid || !nextMeta || !nextTitle) {
            stop('O painel não pôde ser validado. Entre novamente para confirmar o acesso.', true);
            return;
        }

        document.querySelector('.tv-grid').replaceWith(nextGrid);
        document.querySelector('.tv-meta').textContent = nextMeta.textContent;
        document.querySelector('h1').textContent = nextTitle.textContent;
        document.title = page.title;
        panel.dataset.theme = page.body.dataset.theme;
        panel.dataset.refreshSeconds = page.body.dataset.refreshSeconds;
        showStatus('');
    } catch {
        showStatus(navigator.onLine
            ? 'Falha na atualização. Dados exibidos podem estar desatualizados.'
            : 'Sem conexão. Dados exibidos podem estar desatualizados.');
    } finally {
        refreshing = false;
        if (!stopped) {
            timer = setTimeout(refresh, refreshDelay(panel.dataset.refreshSeconds));
        }
    }
}

fullscreen.addEventListener('click', async () => {
    try {
        await document.documentElement.requestFullscreen();
    } catch {
        showStatus('Tela cheia indisponível neste navegador.');
    }
});
window.addEventListener('online', refresh);
window.addEventListener('offline', () => {
    if (!stopped) {
        showStatus('Sem conexão. Dados exibidos podem estar desatualizados.');
    }
});
timer = setTimeout(refresh, refreshDelay(panel.dataset.refreshSeconds));
