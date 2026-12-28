// A phone that is logged in to the app, in this browser, opens the owner's certificate directly.
(() => {
    const cow = document.currentScript.dataset.cow;
    if (/Android/i.test(navigator.userAgent)) document.getElementById('inApp').hidden = false;
    const request = indexedDB.open('incowgnito');
    request.onupgradeneeded = () => request.transaction.abort(); // the app was never used here: do not create its storage
    request.onerror = (e) => e.preventDefault();
    request.onsuccess = () => {
        const db = request.result;
        if (!db.objectStoreNames.contains('kept')) return db.close();
        const get = db.transaction('kept').objectStore('kept').get('data');
        get.onsuccess = () => {
            const { token, state } = get.result ?? {};
            db.close();
            if (token && state?.cows?.some((c) => c.id === cow && c.ownerId === state.me.id)) location.replace(`app/#/cows/${cow}/certificate`);
        };
    };
})();
