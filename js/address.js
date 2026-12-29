// Province, municipality and barangay lists of the permanent address (addressFields in api/places.php).
(() => {
    const folder = new URL('../app/places/', document.currentScript.src);
    const load = (name) => fetch(new URL(`${name}.json`, folder)).then((r) => { if (!r.ok) throw new Error(name); return r.json(); });
    const fill = (select, rows, now) => {
        select.replaceChildren(new Option('Choose', ''), ...rows.map(([code, name]) => new Option(name, code, false, code === now)));
        select.disabled = !rows.length;
    };
    document.querySelectorAll('.address-fields').forEach(async (box) => {
        const [province, town, barangay] = box.querySelectorAll('select'), note = box.querySelector('.address-note'), kept = { ...box.dataset };
        const failed = () => { note.textContent = 'The list of places did not load. Check the connection and reload the page.'; note.classList.add('input-error'); };
        try {
            const index = await load('index');
            const towns = () => index.find((p) => p[0] === province.value)?.[2] ?? [];
            const barangays = async (now) => {
                fill(barangay, []);
                const [p, t] = [province.value, town.value];
                if (!t) return;
                const list = (await load(p))[t] ?? [];
                if (town.value === t) fill(barangay, list, now);
            };
            province.onchange = () => { fill(town, towns()); fill(barangay, []); };
            town.onchange = () => barangays().catch(failed);
            // The system is used in Batangas, so it is chosen first.
            fill(province, index, kept.province || index.find((p) => p[1] === 'Batangas')?.[0]);
            fill(town, towns(), kept.town);
            await barangays(kept.code);
        } catch { failed(); }
    });
})();
