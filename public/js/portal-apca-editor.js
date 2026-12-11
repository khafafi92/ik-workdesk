function filterCategories(section, select, follow) {
    const groups = Array.from(select.querySelectorAll('optgroup'));

    function refresh() {
        const previous = select.value;
        const available = groups.filter(group => group.dataset.section === section.value);
        groups.forEach(group => group.remove());
        select.append(...available);
        select.value = Array.from(select.options).some(option => option.value === previous) ? previous : '';
        follow?.(section.value, select.value);
    }

    section.addEventListener('change', refresh);
    select.addEventListener('change', () => follow?.(section.value, select.value));
    refresh();
}

const editor = document.querySelector('#pa-post-editor-form');
if (editor) {
    const schedule = document.querySelector('#pa-editor-schedule');
    const qms = document.querySelector('#pa-post-qms-field');
    const content = document.querySelector('#pa-post-content');
    const contentLabel = document.querySelector('#pa-post-content-label');
    const videoLinkField = document.querySelector('#pa-post-video-field');
    const attachment = document.querySelector('#pa-editor-attachment');
    const videoUploadHelp = document.querySelector('#pa-editor-video-upload-help');

    filterCategories(document.querySelector('#pa-post-section'), document.querySelector('#pa-post-sub'), (section, category) => {
        const scheduling = section === 'hse' && category === schedule.dataset.schedule;
        const gallery = section === 'hse' && category.startsWith('gallery_hse');
        const linkedVideo = section === 'pojok_serba_serbi' && ['gallery_other_event', 'gallery_project'].includes(category);
        schedule.hidden = !scheduling;
        schedule.disabled = !scheduling;
        qms.hidden = section !== 'qms';
        qms.querySelector('select').disabled = qms.hidden;
        videoLinkField.hidden = !linkedVideo;
        videoLinkField.querySelector('input').disabled = !linkedVideo;
        attachment.accept = attachment.dataset.documents + (linkedVideo ? '' : attachment.dataset.videos);
        videoUploadHelp.hidden = linkedVideo;
        content.required = !(scheduling || gallery || section === 'qms' || linkedVideo);
        contentLabel.textContent = gallery ? 'Keterangan kegiatan' : (section === 'qms' ? 'Keterangan dokumen' : (content.required ? 'Isi konten *' : 'Isi konten'));
    });

    const photos = document.querySelector('#pa-editor-photos');
    const preview = document.querySelector('#pa-editor-preview');
    let urls = [];

    function showPhotos() {
        urls.forEach(url => URL.revokeObjectURL(url));
        urls = [];
        const files = Array.from(photos.files);
        preview.replaceChildren();
        preview.hidden = files.length === 0;

        files.slice(0, 12).forEach((file, index) => {
            const row = document.createElement('li');
            const name = document.createElement('span');
            name.textContent = file.name;
            if (['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                const image = document.createElement('img');
                image.alt = '';
                image.src = URL.createObjectURL(file);
                urls.push(image.src);
                row.append(image);
            }
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'pa-btn pa-btn--secondary';
            remove.textContent = 'Buang';
            remove.setAttribute('aria-label', 'Buang pilihan foto ' + file.name);
            remove.addEventListener('click', () => {
                const remaining = new DataTransfer();
                files.forEach((candidate, position) => {
                    if (position !== index) remaining.items.add(candidate);
                });
                photos.files = remaining.files;
                showPhotos();
                (preview.querySelectorAll('button')[index] || preview.querySelector('button') || photos).focus();
            });
            row.append(name, remove);
            preview.append(row);
        });
        photos.setCustomValidity(files.length > 12 ? 'Maksimal 12 foto per unggahan.' : '');
    }

    photos.addEventListener('change', showPhotos);
    editor.addEventListener('submit', () => {
        document.querySelector('#pa-editor-progress').hidden = false;
        editor.querySelector('button[type="submit"]:not([form])').disabled = true;
    });
}

const pdfForm = document.querySelector('#pa-bulk-pdf-form');
if (pdfForm) {
    const input = pdfForm.querySelector('input[type="file"]');
    const megabyte = 1024 * 1024;
    input.addEventListener('change', () => {
        const files = Array.from(input.files);
        let message = '';
        if (files.length > 10) message = 'Maksimal 10 PDF per unggahan.';
        else if (files.some(file => file.size > 10 * megabyte)) message = 'Setiap PDF maksimal 10 MB.';
        else if (files.reduce((total, file) => total + file.size, 0) > 50 * megabyte) message = 'Ukuran total PDF maksimal 50 MB.';
        input.setCustomValidity(message);
        if (message) input.reportValidity();
    });
    pdfForm.addEventListener('submit', () => {
        pdfForm.querySelector('[role="status"]').hidden = false;
        pdfForm.querySelector('button[type="submit"]').disabled = true;
    });
    window.addEventListener('pageshow', () => {
        pdfForm.querySelector('[role="status"]').hidden = true;
        pdfForm.querySelector('button[type="submit"]').disabled = false;
    });
}

const filter = document.querySelector('#pa-filter-section');
if (filter) filterCategories(filter, document.querySelector('#pa-filter-sub'));

document.querySelectorAll('[data-confirm]').forEach(button => {
    button.addEventListener('click', event => {
        if (!window.confirm(button.dataset.confirm)) event.preventDefault();
    });
});
