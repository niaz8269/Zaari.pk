/**
 * What can this device do? Decides the starting quality tier and whether the 3D showroom is offered at all.
 * Tiers: 'high' | 'balanced' | 'performance'. Returns { ok, tier, reason }.
 */
export function detectCapability(adminDefault = 'auto') {
    let gl = null;
    try {
        const c = document.createElement('canvas');
        gl = c.getContext('webgl2', { failIfMajorPerformanceCaveat: true });
    } catch (e) { gl = null; }
    if (!gl) return { ok: false, tier: null, reason: 'This device or browser cannot run the 3D showroom (WebGL 2 is unavailable or too slow).' };

    const coarse = matchMedia('(pointer: coarse)').matches;
    const small = Math.min(screen.width, screen.height) < 600;
    // Safari (every iPhone and iPad) never reports navigator.deviceMemory. An unknown value must not be read as "weak":
    // iPhones were being put in the lowest tier (30 fps cap), which made zoom and drag feel laggy. Memory only counts when the browser tells us.
    const memKnown = typeof navigator.deviceMemory === 'number';
    const mem = memKnown ? navigator.deviceMemory : 8;
    const cores = navigator.hardwareConcurrency || (coarse ? 4 : 8);

    let tier = 'high';
    if (coarse || small) tier = 'balanced';
    if (mem <= 3 || cores <= 3) tier = 'performance';
    if ((coarse || small) && memKnown && mem <= 4) tier = 'performance';
    if ((coarse || small) && !memKnown && cores <= 2) tier = 'performance';   // very old iPhones; the frame-rate watchdog still steps any phone down if it struggles

    // A visitor on Data Saver or a very slow connection starts light.
    const conn = navigator.connection || {};
    const saveData = !!conn.saveData, slow = ['slow-2g', '2g', '3g'].includes(conn.effectiveType);
    if (saveData && tier !== 'performance') tier = 'performance';

    // The administrator can set the starting quality for everyone; a visitor's own saved choice (below) still wins.
    if (['high', 'balanced', 'performance'].includes(adminDefault)) tier = adminDefault;

    // An earlier automatic step-down (the device struggled) is remembered, and a visitor's own choice always wins.
    try {
        const auto = localStorage.getItem('zs_quality_auto'); if (['balanced', 'performance'].includes(auto) && rank(auto) < rank(tier)) tier = auto;
        const saved = localStorage.getItem('zs_quality'); if (['high', 'balanced', 'performance'].includes(saved)) tier = saved;
    } catch (e) {}

    const ext = gl.getExtension('WEBGL_lose_context'); ext && ext.loseContext();

    return { ok: true, tier, reason: null, coarse, saveData, slow };
}

const rank = (t) => ({ performance: 0, balanced: 1, high: 2 }[t]);

export const QUALITY = {
    high:        { dpr: 2,    envMap: true,  lights: 'full',    screens: true,  detail: 'full',    fpsCap: 0,  antialias: true,  products: 13 },
    balanced:    { dpr: 1.5,  envMap: true,  lights: 'reduced', screens: true,  detail: 'reduced', fpsCap: 0,  antialias: true,  products: 10 },
    performance: { dpr: 1,    envMap: false, lights: 'minimal', screens: false, detail: 'minimal', fpsCap: 30, antialias: false, products: 6 },
};
