(() => {
    const container = document.querySelector(
        'body.firststep-ui > .app-container, ' +
        'body.firststep-ui > .todo-page, ' +
        'body.firststep-ui > .app, ' +
        'body.firststep-ui > .wrap, ' +
        'body.firststep-ui > .firststep-progress'
    );

    const target = container &&
        /auto|scroll/.test(getComputedStyle(container).overflowY)
        ? container
        : document.scrollingElement;

    if (!target) return;

    const url = new URL(location.href);
    url.searchParams.sort();

    const key = 'firststep.scroll.' +
        url.pathname + url.search;

    let switching = false;

    document.querySelectorAll('.firststep-nav-item')
        .forEach(link => {
            link.addEventListener('click', () => {
                switching = true;
            });
        });

    try {
        const saved = sessionStorage.getItem(key);

        if (saved !== null) {
            sessionStorage.removeItem(key);
            requestAnimationFrame(() => {
                target.scrollTop = Number(saved) || 0;
            });
        }
    } catch (_) {}

    window.addEventListener('pagehide', () => {
        if (!switching) return;

        try {
            sessionStorage.setItem(
                key, String(target.scrollTop)
            );
        } catch (_) {}
    });
})();
