const navigation = document.querySelector('.pa-nav');
const channelToggle = document.querySelector('.pa-nav-toggle');
const search = document.querySelector('.pa-header-search');
const searchStatus = search.querySelector('[role="status"]');

channelToggle.setAttribute('aria-expanded', 'false');
channelToggle.hidden = false;

channelToggle.addEventListener('click', () => {
    const expanded = channelToggle.getAttribute('aria-expanded') === 'true';
    channelToggle.setAttribute('aria-expanded', String(!expanded));

    if (expanded) {
        navigation.querySelector('details[open]')?.removeAttribute('open');
    }
});

function closeChannelOutside(event) {
    const openChannel = navigation.querySelector('details[open]');
    if (openChannel && !openChannel.contains(event.target)) {
        openChannel.open = false;
    }
}

document.addEventListener('pointerdown', closeChannelOutside);
document.addEventListener('focusin', closeChannelOutside);

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
        return;
    }

    const openChannel = navigation.querySelector('details[open]');
    if (openChannel) {
        const returnFocus = openChannel.contains(document.activeElement);
        openChannel.open = false;
        if (returnFocus) {
            openChannel.querySelector('summary').focus();
        }
    } else if (channelToggle.offsetWidth && channelToggle.getAttribute('aria-expanded') === 'true'
        && (channelToggle === document.activeElement || navigation.contains(document.activeElement))) {
        if (navigation.contains(document.activeElement)) {
            channelToggle.focus();
        }
        channelToggle.setAttribute('aria-expanded', 'false');
    }
});

search.addEventListener('submit', () => {
    searchStatus.textContent = 'Mencari…';
});

window.addEventListener('pageshow', () => {
    searchStatus.textContent = '';
});

document.querySelectorAll('[data-pa-youtube]').forEach(poster => {
    const id = poster.dataset.paYoutube;
    if (!/^[A-Za-z0-9_-]{11}$/.test(id)) return;

    poster.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        const player = document.createElement('iframe');
        player.src = `https://www.youtube-nocookie.com/embed/${id}?autoplay=1&playsinline=1`;
        player.title = poster.getAttribute('aria-label');
        player.referrerPolicy = 'strict-origin-when-cross-origin';
        player.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        player.allowFullscreen = true;
        poster.replaceWith(player);
        player.focus();
    });
});
