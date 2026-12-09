// The pages checked by every end-to-end test. Slugs are discovered from the running site, so nothing is hard-coded to one database.
export async function discover(request) {
    const first = async (path, re) => { const html = await (await request.get(path)).text(); const m = html.match(re); return m ? m[1] : null; };
    const product = await first('/shop', /href="[^"]*\/product\/([a-z0-9-]+)"/);
    const category = await first('/', /href="[^"]*\/category\/([a-z0-9-]+)"/);
    const collection = await first('/collections', /href="[^"]*\/collections\/([a-z0-9-]+)"/);
    const page = await first('/', /href="[^"]*\/page\/([a-z0-9-]+)"/);
    const post = await first('/journal', /href="[^"]*\/journal\/(?!category)([a-z0-9-]+)"/);
    const brand = await first('/shop', /href="[^"]*\/brand\/([a-z0-9-]+)"/);
    return [
        { name: 'home', path: '/' },
        { name: 'shop', path: '/shop' },
        category && { name: 'category', path: `/category/${category}` },
        { name: 'collections', path: '/collections' },
        collection && { name: 'collection', path: `/collections/${collection}` },
        product && { name: 'product', path: `/product/${product}` },
        brand && { name: 'brand', path: `/brand/${brand}` },
        { name: 'search', path: '/search?q=sneaker' },
        { name: 'cart', path: '/cart' },
        { name: 'checkout-empty', path: '/checkout', allowRedirect: true },
        { name: 'journal', path: '/journal' },
        post && { name: 'journal-post', path: `/journal/${post}` },
        page && { name: 'page', path: `/page/${page}` },
        { name: 'faqs', path: '/faqs' },
        { name: 'size-guide', path: '/size-guide' },
        { name: 'track-order', path: '/track-order' },
        { name: 'virtual-store', path: '/virtual-store' },
        { name: 'login', path: '/login' },
        { name: 'register', path: '/register' },
        { name: 'wishlist', path: '/wishlist' },
        { name: 'not-found', path: '/no-such-page-qa', status: 404 },
    ].filter(Boolean);
}
