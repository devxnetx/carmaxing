/**
 * An unfinished ad, kept in this browser only, photos included.
 * Fields and photos are separate records, so typing does not write all the photos again.
 */
const KEEP_FOR = 30 * 24 * 60 * 60 * 1000;

let opened;

function database() {
    opened ??= new Promise((resolve, reject) => {
        const request = indexedDB.open('ad-drafts', 1);
        request.onupgradeneeded = () => request.result.createObjectStore('drafts', { keyPath: 'id' });
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });

    return opened;
}

/** Without a draft the form still works, so a browser that refuses storage is not an error. */
async function run(mode, action) {
    try {
        const db = await database();

        return await new Promise((resolve, reject) => {
            const transaction = db.transaction('drafts', mode);
            const request = action(transaction.objectStore('drafts'));
            transaction.oncomplete = () => resolve(request?.result);
            transaction.onerror = () => reject(transaction.error);
            transaction.onabort = () => reject(transaction.error);
        });
    } catch {
        return undefined;
    }
}

export function saveFields(key, fields, step) {
    return run('readwrite', (store) => store.put({ id: `${key}:fields`, fields, step, savedAt: Date.now() }));
}

export function savePhotos(key, files) {
    return run('readwrite', (store) => store.put({ id: `${key}:photos`, files, savedAt: Date.now() }));
}

export async function loadDraft(key) {
    const records = (await run('readonly', (store) => store.getAll())) || [];
    const fresh = records.filter((record) => Date.now() - record.savedAt < KEEP_FOR);

    if (fresh.length < records.length) {
        await run('readwrite', (store) => {
            records.filter((record) => !fresh.includes(record)).forEach((record) => store.delete(record.id));
        });
    }

    const saved = fresh.find((record) => record.id === `${key}:fields`);

    return {
        fields: saved?.fields || null,
        step: saved?.step || 0,
        photos: fresh.find((record) => record.id === `${key}:photos`)?.files || [],
    };
}

export function forgetDraft(key) {
    return run('readwrite', (store) => {
        store.delete(`${key}:fields`);
        store.delete(`${key}:photos`);
    });
}
