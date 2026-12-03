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
