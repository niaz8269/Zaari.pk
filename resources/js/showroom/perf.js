/**
 * Frame-time watchdog. Feed it the time of each frame; it reports "slow" when most frames in a recent window were
 * slower than the target. Pure logic (no DOM) so it can be tested on its own.
 */
export function createMonitor({ windowFrames = 120, slowFps = 22, slowShare = 0.6, warmup = 60 } = {}) {
    const limit = 1 / slowFps; let seen = 0, slow = 0, n = 0, fired = false;

    return {
        /** @returns {boolean} true once, when the window is judged too slow */
        push(dt) {
            if (fired) return false;
            if (++seen <= warmup) return false;               // ignore the first frames (shader compilation, texture uploads)
            n++; if (dt > limit) slow++;
            if (n >= windowFrames) {
                if (slow / n >= slowShare) { fired = true; return true; }
                n = 0; slow = 0;                               // a good window: start counting afresh
            }
            return false;
        },
        reset() { seen = 0; slow = 0; n = 0; fired = false; },
    };
}

/** The next quality step down, or null when already at the lowest. */
export const stepDown = (tier) => ({ high: 'balanced', balanced: 'performance' }[tier] || null);
