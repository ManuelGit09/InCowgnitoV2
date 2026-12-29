// Every photo on the website starts here: "Use camera" or "Upload a photo".
// const file = await askPhoto('Front of the cow'); // null when the person closes the question
// const file = await askPhoto('Front of the cow', 'front'); // also checks, before sending, that it is a cow and the right side
// const file = await askPhoto('Front of the cow', 'front', { left: 'photo address' }); // also that it is not another cow than in these photos
(() => {
    const checker = new URL('../app/photo-check.js' + new URL(document.currentScript.src).search, document.currentScript.src).href;
    const coats = new Map(); // photo address: coat, so each photo is looked at once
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

    window.askPhoto = (title, view, others = {}) => new Promise((done) => {
        let stream = null;
        const heading = el('h2', { textContent: title });
        const note = el('p', { className: 'photo-choice-note', textContent: 'How do you want to add this photo?' });
        const body = el('div', { className: 'photo-choice-body' });
        const cancel = button('fa-arrow-left', 'Back');
        const box = el('dialog', { className: 'photo-choice' }, heading, note, body, cancel);
        box.setAttribute('aria-label', title);
        let shown = '';
        const stop = () => { stream?.getTracks().forEach((t) => t.stop()); stream = null; };
        const finish = (file) => { stop(); URL.revokeObjectURL(shown); box.close(); box.remove(); done(file); };
        const again = () => { note.className = 'photo-choice-note'; note.textContent = 'How do you want to add this photo?'; choose(); };
        /** Other photos, such as certificates, are used directly. */
        const got = async (file) => {
            stop();
            if (!view) return finish(file);
            URL.revokeObjectURL(shown);
            shown = URL.createObjectURL(file);
            const picture = el('img', { src: shown, alt: title });
            note.className = 'photo-choice-note';
            note.textContent = 'Checking the photo…';
            body.replaceChildren(picture);
            // One small copy is made first, so a turned phone photo is checked the right way up.
            const small = await window.smallPhoto(file).then((c) => window.photoFile(c, 'photo.jpg')).catch(() => null);
            const tell = (text, ...buttons) => { note.className = 'photo-choice-note warn'; note.textContent = text; body.replaceChildren(picture, ...buttons); buttons[0].focus(); };
            const retry = (look) => { const b = button('fa-redo-alt', 'Try another photo', look); b.onclick = again; return b; };
            if (!small) return box.isConnected && tell('This file cannot be opened. Use a JPG or PNG photo.', retry('btn-primary'));
            const tools = await import(checker).catch(() => null);
            const answer = await tools?.check(small).catch(() => null);
            if (!box.isConnected) return;
            const use = (text, look) => { const b = button('fa-check', text, look); b.onclick = () => finish(file); return b; };
            if (!answer) return tell(`This browser cannot check the photo. Make sure it shows the ${view} side of the cow.`, use('Use this photo', 'btn-primary'), retry());
            if (!answer.isCow) return tell('No cow was found in this photo, so it cannot be used. Add a clear photo of the whole cow.', retry('btn-primary'));
            if (answer.side && answer.side !== view) return tell(`This looks like the ${answer.side} side, so it cannot be used as the ${view} side. Try a photo that shows the ${view} of the cow.`, retry('btn-primary'));
            if (answer.coat) {
                const theirs = {};
                for (const [v, src] of Object.entries(others)) {
                    if (v === view || !src || !box.isConnected) continue;
                    if (!coats.has(src)) coats.set(src, (await tools.check(src).catch(() => null))?.coat ?? null);
                    theirs[v] = coats.get(src);
                }
                if (!box.isConnected) return;
                const other = tools.otherCow(theirs, view, answer.coat);
                if (other) return tell(`This looks like another cow. ${tools.otherCowText(theirs, other, answer.coat)} If the ${other} photo is the wrong one, go back and press Remove all photos.`, retry('btn-primary'));
            }
            finish(file);
        };
        box.oncancel = (e) => { e.preventDefault(); finish(null); };
        cancel.onclick = () => finish(null);

        const choose = () => {
            const camera = button('fa-camera', 'Use camera', 'btn-primary'), upload = button('fa-upload', 'Upload a photo');
            camera.onclick = openCamera;
            upload.onclick = async () => { const file = await pickFile(false); if (file) got(file); };
            body.replaceChildren(camera, upload);
        };
        const openCamera = async () => {
            // Browsers allow the live camera only on HTTPS or on this PC. Phones use their own camera app instead.
            if (!navigator.mediaDevices?.getUserMedia) {
                if (matchMedia('(pointer: coarse)').matches) { const file = await pickFile(true); if (file) got(file); return; }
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
            const take = button('fa-camera', 'Take photo', 'btn-primary'), back = button('fa-redo-alt', 'Choose again');
            take.disabled = true;
            // Some cameras first send a tiny black picture.
            video.ontimeupdate = () => { take.disabled = video.videoWidth < 100; };
            take.onclick = () => {
                const c = el('canvas', { width: video.videoWidth, height: video.videoHeight });
                c.getContext('2d').drawImage(video, 0, 0);
                c.toBlob((b) => got(new File([b], `camera_${Date.now()}.jpg`, { type: 'image/jpeg' })), 'image/jpeg', 0.92);
            };
            back.onclick = () => { stop(); again(); };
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
