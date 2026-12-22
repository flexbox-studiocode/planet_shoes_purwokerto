import test from 'node:test';
import assert from 'node:assert/strict';
import { beginDemo, canReset, hasChallenge, resendDemo, verifyDemo, OTP_DURATION, RESEND_DELAY } from '../../resources/js/auth-preview-state.js';

const now = 1_000_000;

test('registration requires a valid six digit code and consumes the challenge', () => {
  const state = beginDemo('register', 'Demo@Example.test', now, '000123');
  assert.equal(state.email, 'd••••@example.test');
  assert.equal(verifyDemo(state, 'register', '00123', now).error, 'incomplete');
  assert.equal(verifyDemo(state, 'reset', '000123', now).error, 'restart');
  const result = verifyDemo(state, 'register', '000123', now);
  assert.equal(result.state.stage, 'registered');
  assert.equal(result.state.code, undefined);
  assert.equal(verifyDemo(result.state, 'register', '000123', now).error, 'restart');
});

test('reset grant exists only after verification and expires after ten minutes', () => {
  const state = beginDemo('reset', 'demo@example.test', now, '000123');
  assert.equal(canReset(state, now), false);
  const result = verifyDemo(state, 'reset', '000123', now);
  assert.equal(canReset(result.state, now + OTP_DURATION - 1), true);
  assert.equal(canReset(result.state, now + OTP_DURATION), false);
});

test('resend cooldown replaces the code without clearing active wrong attempts', () => {
  let state = beginDemo('reset', 'demo@example.test', now, '000123');
  state = verifyDemo(state, 'reset', '000999', now).state;
  assert.equal(resendDemo(state, 'reset', now + RESEND_DELAY - 1, '000456').error, 'cooldown');
  state = resendDemo(state, 'reset', now + RESEND_DELAY, '000456').state;
  assert.equal(state.attempts, 1);
  assert.equal(verifyDemo(state, 'reset', '000123', now + RESEND_DELAY).error, 'invalid');
  assert.equal(verifyDemo(state, 'reset', '000456', now + RESEND_DELAY).state.stage, 'grant');
});

test('five wrong codes lock attempts until the window elapses, and new code is needed after expiry', () => {
  let state = beginDemo('register', 'demo@example.test', now, '123456');
  for (let attempt = 1; attempt <= 5; attempt++) {
    const result = verifyDemo(state, 'register', '654321', now);
    assert.equal(result.error, attempt < 5 ? 'invalid' : 'locked');
    state = result.state;
  }
  assert.equal(resendDemo(state, 'register', now + RESEND_DELAY, '654321').error, 'locked');
  assert.equal(verifyDemo(state, 'register', '123456', now + OTP_DURATION).error, 'expired');
  const replacement = resendDemo(state, 'register', now + OTP_DURATION, '111111').state;
  assert.equal(replacement.attempts, 0);
  assert.equal(verifyDemo(replacement, 'register', '111111', now + OTP_DURATION).state.stage, 'registered');
  assert.equal(hasChallenge(state, 'register', now + 30 * 60_000), false);
});

test('a replacement code cannot outlive the absolute flow deadline', () => {
  const state = beginDemo('reset', 'demo@example.test', now, '123456');
  const replacement = resendDemo(state, 'reset', now + 29 * 60_000, '654321').state;
  assert.equal(replacement.expiresAt, state.flowExpiresAt);
});
