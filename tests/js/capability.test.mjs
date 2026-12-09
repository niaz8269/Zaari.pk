// Run with:  node --test tests/js/capability.test.mjs
// Checks which quality tier a device gets, with the browser's answers faked (no real browser needed).
import { test } from 'node:test';
import assert from 'node:assert/strict';

function fake({ coarse = false, width = 1280, deviceMemory, cores = 8, conn = {} } = {}) {
    const gl = { getExtension: () => ({ loseContext() {} }) };
    globalThis.document = { createElement: () => ({ getContext: () => gl }) };
    globalThis.matchMedia = (q) => ({ matches: /pointer: coarse/.test(q) ? coarse : false });
    globalThis.screen = { width, height: width * 2 };
    Object.defineProperty(globalThis, 'navigator', { value: { deviceMemory, hardwareConcurrency: cores, connection: conn }, configurable: true });
    globalThis.localStorage = { getItem: () => null };
}
const { detectCapability } = await import('../../resources/js/showroom/capability.js');
const tier = (o) => { fake(o); return detectCapability('auto').tier; };

test('an iPhone (Safari reports no memory, 6 cores) gets balanced, not the capped lowest tier', () => {
    assert.equal(tier({ coarse: true, width: 390, deviceMemory: undefined, cores: 6 }), 'balanced');
});
test('an iPhone with 4 cores is still balanced; the frame-rate watchdog steps it down if it struggles', () => {
    assert.equal(tier({ coarse: true, width: 390, deviceMemory: undefined, cores: 4 }), 'balanced');
});
test('a very old iPhone (2 cores) starts on the lightest tier', () => {
    assert.equal(tier({ coarse: true, width: 375, deviceMemory: undefined, cores: 2 }), 'performance');
});
test('an Android phone that reports 4 GB or less starts light', () => {
    assert.equal(tier({ coarse: true, width: 412, deviceMemory: 4, cores: 8 }), 'performance');
    assert.equal(tier({ coarse: true, width: 412, deviceMemory: 2, cores: 8 }), 'performance');
});
test('a stronger Android phone (8 GB) is balanced', () => {
    assert.equal(tier({ coarse: true, width: 412, deviceMemory: 8, cores: 8 }), 'balanced');
});
test('a desktop is high; a weak desktop is light', () => {
    assert.equal(tier({ coarse: false, deviceMemory: 8, cores: 8 }), 'high');
    assert.equal(tier({ coarse: false, deviceMemory: 2, cores: 8 }), 'performance');
});
test('Data Saver always starts light', () => {
    assert.equal(tier({ coarse: true, width: 390, deviceMemory: undefined, cores: 6, conn: { saveData: true } }), 'performance');
});
