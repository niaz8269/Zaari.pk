/** Talking to Laravel. Product data is fetched once; availability is asked again live, never cached. */
export async function fetchShowroomData(url) {
    const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!res.ok) throw new Error('The showroom could not load the current stock.');
    const json = await res.json();

    return json.departments || [];
}

let controller = null;
export async function fetchAvailability(url, ids) {
    if (!ids.length) return [];
    if (controller) controller.abort();                       // only the latest question matters
    controller = new AbortController();
    try {
        const res = await fetch(`${url}?ids=${ids.slice(0, 60).join(',')}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal, cache: 'no-store' });
        if (!res.ok) return [];

        return (await res.json()).items || [];
    } catch (e) { return []; }
}

export const money = (n) => 'Rs. ' + Number(n).toLocaleString('en-PK');
