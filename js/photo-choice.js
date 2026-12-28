// Every photo on the website starts here: "Use camera" or "Upload a photo".
// const file = await askPhoto('Front of the cow'); // null when the person closes the question
(() => {
    const el = (tag, props = {}, ...children) => { const e = Object.assign(document.createElement(tag), props); e.append(...children); return e; };
    const button = (icon, text, look = 'btn-secondary') => el('button', { type: 'button', className: `btn ${look} btn-block`, innerHTML: `<i class="fas ${icon}" aria-hidden="true"></i> ${text}` });

    /** Opens the files of the computer or phone. camera: the phone opens its own camera. */
    const pickFile = (camera) => new Promise((done) => {
        const input = el('input', { type: 'file', accept: 'image/*', hidden: true });
        if (camera) input.setAttribute('capture', 'environment');
        input.onchange = () => { done(input.files[0] ?? null); input.remove(); };
        input.oncancel = () => { done(null); input.remove(); };
        document.body.append(input);
        input.click();
    });

    window.askPhoto = (title) => new Promise((done) => {
        let stream = null;
        const heading = el('h2', { textContent: title });
        const note = el('p', { className: 'photo-choice-note', textContent: 'How do you want to add this photo?' });
        const body = el('div', { className: 'photo-choice-body' });
        const cancel = button('fa-times', 'Cancel');
        const box = el('dialog', { className: 'photo-choice' }, heading, note, body, cancel);
        box.setAttribute('aria-label', title);
        const finish = (file) => { stream?.getTracks().forEach((t) => t.stop()); stream = null; box.close(); box.remove(); done(file); };
        box.oncancel = (e) => { e.preventDefault(); finish(null); };
        cancel.onclick = () => finish(null);

        const choose = () => {
            const camera = button('fa-camera', 'Use camera', 'btn-primary'), upload = button('fa-upload', 'Upload a photo');
            camera.onclick = openCamera;
            upload.onclick = async () => { const file = await pickFile(false); if (file) finish(file); };
            body.replaceChildren(camera, upload);
        };
        const openCamera = async () => {
            // Browsers allow the live camera only on HTTPS or on this PC. Phones use their own camera app instead.
            if (!navigator.mediaDevices?.getUserMedia) {
                if (matchMedia('(pointer: coarse)').matches) { const file = await pickFile(true); if (file) finish(file); return; }
                note.textContent = 'The camera works only on the server PC or on a phone. Please upload a photo.';
                return;
            }
            note.textContent = 'Opening the camera…';
            try { stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1920 } } }); }
            catch (e) {
                note.textContent = e.name === 'NotAllowedError' ? 'The camera is blocked. Allow it in the browser, or upload a photo.' : 'No camera was found. Please upload a photo.';
                return;
            }
            if (!box.isConnected) return stream.getTracks().forEach((t) => t.stop());
            const video = el('video', { autoplay: true, playsInline: true, muted: true, srcObject: stream });
            const take = button('fa-camera', 'Take photo', 'btn-primary'), back = button('fa-arrow-left', 'Back');
            take.disabled = true;
            // Some cameras first send a tiny black picture.
            video.ontimeupdate = () => { take.disabled = video.videoWidth < 100; };
            take.onclick = () => {
                const c = el('canvas', { width: video.videoWidth, height: video.videoHeight });
                c.getContext('2d').drawImage(video, 0, 0);
                c.toBlob((b) => finish(new File([b], `camera_${Date.now()}.jpg`, { type: 'image/jpeg' })), 'image/jpeg', 0.92);
            };
            back.onclick = () => { stream.getTracks().forEach((t) => t.stop()); stream = null; note.textContent = 'How do you want to add this photo?'; choose(); };
            note.textContent = 'Hold steady, then take the photo.';
            body.replaceChildren(video, take, back);
        };
        choose();
        document.body.append(box);
        box.showModal();
    });

    /** Phone photos are large, so they are made smaller before sending. Returns a canvas. */
    window.smallPhoto = async (file) => {
        const pic = await createImageBitmap(file), k = Math.min(1, 1600 / Math.max(pic.width, pic.height));
        const c = el('canvas', { width: Math.round(pic.width * k), height: Math.round(pic.height * k) }), g = c.getContext('2d');
        g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(pic, 0, 0, c.width, c.height);
        return c;
    };
    window.photoFile = async (canvas, name) => new File([await new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', 0.88))], name, { type: 'image/jpeg' });
})();
