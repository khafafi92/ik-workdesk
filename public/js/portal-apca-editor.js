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
    window.addEventListener('pageshow', refresh);
    refresh();
}

const editor = document.querySelector('#pa-post-editor-form');
if (editor) {
    const schedule = document.querySelector('#pa-editor-schedule');
    const qms = document.querySelector('#pa-post-qms-field');
    const content = document.querySelector('#pa-post-content');
    const contentLabel = document.querySelector('#pa-post-content-label');
    const videoLinkFields = editor.querySelectorAll('[data-pa-video-field]');
    const attachment = document.querySelector('#pa-editor-attachment');
    const attachmentLabel = document.querySelector('#pa-editor-attachment-label');
    const photosLabel = document.querySelector('#pa-editor-photos-label');
    const videoUploadHelp = document.querySelector('#pa-editor-video-upload-help');
    const attachmentHelp = document.querySelector('#pa-editor-attachment-help');
    const documentsHelp = document.querySelector('#pa-editor-documents-help');
    const title = document.querySelector('#pa-post-title');
    const titleRequired = document.querySelector('#pa-post-title-required');
    const singleFields = editor.querySelectorAll('[data-pa-batch-hide]');
    const newPost = !editor.elements.namedItem('id');
    const savedAttachment = !!document.querySelector('#remove-attachment');
    const categorySelect = document.querySelector('#pa-post-sub');
    const generalHelp = document.querySelector('#pa-tips-general-help');
    const tipsHelp = document.querySelector('#pa-tips-picker-help');
    const tipsFiles = document.querySelector('#pa-tips-files');
    const tipsCount = document.querySelector('#pa-tips-count');
    const tipsEditHelp = document.querySelector('#pa-tips-edit-help');
    const save = editor.querySelector('button[type="submit"]:not([form])');
    const publishLabel = document.querySelector('#pa-editor-publish-label');
    const isDocument = file => /\.(pdf|docx?|xlsx?|pptx?)$/i.test(file.name);
    let selectedTips = [];
    let qmsSection = false;
    let tips = false;
    let generalPojok = false;

    function setTipsFiles(files) {
        const selection = new DataTransfer();
        files.forEach(file => selection.items.add(file));
        attachment.files = selection.files;
        refreshAttachment();
    }

    function showTipsFiles(files) {
        selectedTips = files;
        tipsCount.hidden = tipsFiles.hidden = !files.length;
        tipsCount.textContent = files.length ? `${files.length} file dipilih` : '';
        tipsFiles.replaceChildren();
        files.forEach((file, index) => {
            const row = document.createElement('li');
            const name = document.createElement('span');
            name.textContent = file.name;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'pa-btn pa-btn--secondary';
            remove.textContent = 'Buang';
            remove.setAttribute('aria-label', 'Buang pilihan ' + file.name);
            remove.addEventListener('click', () => {
                setTipsFiles(files.filter((_, i) => i !== index));
                (tipsFiles.querySelectorAll('button')[index] || attachment).focus();
            });
            row.append(name, remove);
            tipsFiles.append(row);
        });
    }

    function refreshAttachment() {
        const files = Array.from(attachment.files);
        const documents = tips || (newPost && qmsSection);
        const batch = documents && files.length > 1;
        const megabyte = 1024 * 1024;
        let message = '';
        if (files.length > 1 && !batch) message = 'Pilih satu lampiran untuk kategori ini.';
        else if (batch && !files.every(isDocument)) message = 'Pilih dokumen PDF, Word, Excel, atau PowerPoint.';
        else if (batch && files.some(file => file.size > 10 * megabyte)) message = 'Setiap dokumen maksimal 10 MB.';
        else if (batch && files.reduce((total, file) => total + file.size, 0) > 50 * megabyte) message = 'Ukuran total dokumen maksimal 50 MB.';
        attachment.setCustomValidity(message);
        singleFields.forEach(field => {
            field.hidden = batch;
            field.querySelector(':is(input, textarea)').disabled = batch;
        });
        qms.hidden = !qmsSection;
        qms.querySelector('select').disabled = qms.hidden;
        if (tips) {
            content.required = !savedAttachment && files.length === 0;
            contentLabel.textContent = content.required ? 'Isi konten *' : 'Keterangan dokumen';
        }
        title.required = !(batch || (newPost && documents && files.length > 0));
        titleRequired.hidden = !title.required;
        const pickingTips = tips && !!tipsFiles;
        if (tipsFiles) {
            tipsHelp.hidden = !pickingTips || (!newPost && !batch);
            showTipsFiles(pickingTips ? files : []);
        }
        const creatingFromEdit = batch && !newPost;
        save.textContent = creatingFromEdit ? 'Simpan sebagai entri baru' : 'Simpan Konten';
        if (publishLabel) publishLabel.textContent = creatingFromEdit
            ? 'Publikasikan entri baru di Portal Apca Group'
            : 'Publikasikan di Portal Apca Group';
        documentsHelp.hidden = !newPost || !qmsSection;
        attachmentHelp.hidden = batch;
        const help = [attachmentHelp, documentsHelp, tipsHelp, generalHelp, tipsEditHelp].filter(el => el && !el.hidden);
        attachment.setAttribute('aria-describedby', help.map(el => el.id).join(' '));
    }

    filterCategories(document.querySelector('#pa-post-section'), categorySelect, (section, category) => {
        const scheduling = section === 'hse' && category === schedule.dataset.schedule;
        const hseGallery = section === 'hse' && category.startsWith('gallery_hse');
        const linkedVideo = section === 'pojok_serba_serbi' && ['gallery_other_event', 'gallery_project'].includes(category);
        const gallery = hseGallery || linkedVideo;
        schedule.hidden = !scheduling;
        schedule.disabled = !scheduling;
        qmsSection = section === 'qms';
        tips = section === 'pojok_serba_serbi' && category === 'informasi_tips';
        generalPojok = newPost && section === 'pojok_serba_serbi' && category === '';
        if (generalHelp) generalHelp.hidden = !generalPojok;
        if (tipsEditHelp) tipsEditHelp.hidden = !tips;
        videoLinkFields.forEach(field => {
            field.hidden = !linkedVideo;
            field.querySelector('input').disabled = !linkedVideo;
        });
        attachment.accept = attachment.dataset.documents + (linkedVideo ? '' : attachment.dataset.videos);
        const documents = tips || (newPost && qmsSection);
        attachment.multiple = generalPojok || documents;
        attachment.name = documents ? 'documents[]' : 'attachment';
        attachmentLabel.textContent = generalPojok || tips ? 'Lampiran (bisa pilih beberapa PDF)' : linkedVideo ? 'Lampiran tambahan' : 'Lampiran';
        photosLabel.textContent = gallery ? 'Unggah foto kegiatan' : 'Foto';
        videoUploadHelp.hidden = linkedVideo;
        content.required = !(scheduling || gallery || section === 'qms');
        contentLabel.textContent = gallery ? 'Keterangan kegiatan' : (section === 'qms' ? 'Keterangan dokumen' : (content.required ? 'Isi konten *' : 'Isi konten'));
        refreshAttachment();
    });
    attachment.addEventListener('change', () => {
        const chosen = Array.from(attachment.files);
        if (generalPojok && chosen.length > 1 && chosen.every(isDocument)) {
            categorySelect.value = 'informasi_tips';
            categorySelect.dispatchEvent(new Event('change'));
            attachment.reportValidity();
            return;
        }
        if (selectedTips.length && chosen.length && selectedTips.every(isDocument) && chosen.every(isDocument)) {
            const additions = chosen.filter(file => !selectedTips.some(previous =>
                previous.name === file.name && previous.size === file.size && previous.lastModified === file.lastModified
            ));
            setTipsFiles([...selectedTips, ...additions]);
        } else {
            refreshAttachment();
        }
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
        const message = files.length > 12 ? 'Maksimal 12 foto per unggahan.'
            : files.some(file => file.size > 10 * 1024 * 1024) ? 'Setiap foto maksimal 10 MB.' : '';
        photos.setCustomValidity(message);
    }

    photos.addEventListener('change', showPhotos);
    const progress = document.querySelector('#pa-editor-progress');
    const uploadError = document.querySelector('#pa-editor-upload-error');
    const submitUrl = new URL(editor.getAttribute('action'), document.baseURI);

    editor.addEventListener('submit', async event => {
        progress.hidden = false;
        uploadError.hidden = true;
        save.disabled = true;

        if (!attachment.multiple || attachment.files.length < 2) return;

        event.preventDefault();
        const fields = new FormData(editor);
        if (tips && !newPost) fields.delete('id');
        const fieldsets = Array.from(editor.querySelectorAll('fieldset:not(:disabled)'));
        fieldsets.forEach(fieldset => fieldset.disabled = true);
        try {
            const encoded = new Response(fields);
            const payload = new FormData();
            payload.set('_token', fields.get('_token'));
            payload.set('qms_boundary', encoded.headers.get('Content-Type').split('boundary=')[1]);
            payload.set('qms_batch', await encoded.blob(), 'dokumen-qms.multipart');

            const response = await fetch(submitUrl, { method: 'POST', body: payload });
            if (response.ok && response.redirected && new URL(response.url).pathname === submitUrl.pathname) {
                window.location.assign(response.url);
                return;
            }

            const result = new DOMParser().parseFromString(await response.text(), 'text/html');
            throw new Error(result.querySelector('.pa-editor-error')?.textContent.trim()
                || 'Dokumen belum tersimpan. Periksa koneksi atau muat ulang jika sesi Anda berakhir.');
        } catch (error) {
            uploadError.textContent = error instanceof TypeError
                ? 'Koneksi terputus. Periksa daftar dokumen sebelum mengirim ulang.'
                : error.message;
            uploadError.hidden = false;
            fieldsets.forEach(fieldset => fieldset.disabled = false);
            progress.hidden = true;
            save.disabled = false;
            save.focus();
        }
    });
    window.addEventListener('pageshow', () => {
        progress.hidden = true;
        save.disabled = false;
    });
}

const filter = document.querySelector('#pa-filter-section');
if (filter) filterCategories(filter, document.querySelector('#pa-filter-sub'));

document.querySelectorAll('[data-confirm]').forEach(button => {
    button.addEventListener('click', event => {
        if (!window.confirm(button.dataset.confirm)) event.preventDefault();
    });
});
