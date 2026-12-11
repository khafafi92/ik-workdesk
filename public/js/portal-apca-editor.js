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
    const attachmentHelp = document.querySelector('#pa-editor-attachment-help');
    const pdfHelp = document.querySelector('#pa-editor-pdf-help');
    const title = document.querySelector('#pa-post-title');
    const titleRequired = document.querySelector('#pa-post-title-required');
    const singleFields = editor.querySelectorAll('[data-pa-batch-hide]');
    const pdfCategories = attachment.dataset.pdfCategories.split(',').filter(Boolean);
    let qmsSection = false;

    function refreshAttachment() {
        const files = Array.from(attachment.files);
        const batch = attachment.multiple && files.length > 1;
        const megabyte = 1024 * 1024;
        let message = '';
        if (files.length > 1 && !batch) message = 'Pilih satu lampiran untuk kategori ini.';
        else if (batch && files.some(file => !/\.pdf$/i.test(file.name))) message = 'Pilih PDF saja saat mengunggah beberapa file.';
        else if (batch && files.length > 10) message = 'Maksimal 10 PDF per unggahan.';
        else if (batch && files.some(file => file.size > 10 * megabyte)) message = 'Setiap PDF maksimal 10 MB.';
        else if (batch && files.reduce((total, file) => total + file.size, 0) > 50 * megabyte) message = 'Ukuran total PDF maksimal 50 MB.';
        attachment.setCustomValidity(message);
        singleFields.forEach(field => {
            field.hidden = batch;
            field.querySelector(':is(input, textarea)').disabled = batch;
        });
        qms.hidden = !qmsSection || batch;
        qms.querySelector('select').disabled = qms.hidden;
        title.required = !(attachment.multiple && files.length > 0);
        titleRequired.hidden = !title.required;
        pdfHelp.hidden = !attachment.multiple;
        attachmentHelp.hidden = batch;
        attachment.setAttribute('aria-describedby', batch ? pdfHelp.id : attachment.multiple ? `${attachmentHelp.id} ${pdfHelp.id}` : attachmentHelp.id);
    }

    filterCategories(document.querySelector('#pa-post-section'), document.querySelector('#pa-post-sub'), (section, category) => {
        const scheduling = section === 'hse' && category === schedule.dataset.schedule;
        const gallery = section === 'hse' && category.startsWith('gallery_hse');
        const linkedVideo = section === 'pojok_serba_serbi' && ['gallery_other_event', 'gallery_project'].includes(category);
        schedule.hidden = !scheduling;
        schedule.disabled = !scheduling;
        qmsSection = section === 'qms';
        videoLinkField.hidden = !linkedVideo;
        videoLinkField.querySelector('input').disabled = !linkedVideo;
        attachment.accept = attachment.dataset.documents + (linkedVideo ? '' : attachment.dataset.videos);
        attachment.multiple = qmsSection && pdfCategories.includes(category);
        attachment.name = attachment.multiple ? 'pdfs[]' : 'attachment';
        videoUploadHelp.hidden = linkedVideo;
        content.required = !(scheduling || gallery || section === 'qms' || linkedVideo);
        contentLabel.textContent = gallery ? 'Keterangan kegiatan' : (section === 'qms' ? 'Keterangan dokumen' : (content.required ? 'Isi konten *' : 'Isi konten'));
        refreshAttachment();
    });
    attachment.addEventListener('change', () => {
        refreshAttachment();
        attachment.reportValidity();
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
    window.addEventListener('pageshow', () => {
        document.querySelector('#pa-editor-progress').hidden = true;
        editor.querySelector('button[type="submit"]:not([form])').disabled = false;
    });
}

const filter = document.querySelector('#pa-filter-section');
if (filter) filterCategories(filter, document.querySelector('#pa-filter-sub'));

document.querySelectorAll('[data-confirm]').forEach(button => {
    button.addEventListener('click', event => {
        if (!window.confirm(button.dataset.confirm)) event.preventDefault();
    });
});
