// Client-only demo state. This module does not authenticate customers or send mail.
export const DEMO_KEY = 'planet-shoes:auth-demo';
export const OTP_DURATION = 10 * 60_000;
export const RESEND_DELAY = 60_000;
const FLOW_DURATION = 30 * 60_000;
const MAX_ATTEMPTS = 5;

export function maskEmail(email) {
  const [local, domain] = email.trim().toLowerCase().split('@');
  return `${local.slice(0, 1)}••••@${domain}`;
}

export function generateDemoCode(previous) {
  let code;
  do {
    const digits = crypto.getRandomValues(new Uint8Array(6));
    code = Array.from(digits, digit => digit % 10).join('');
  } while (code === previous);
  return code;
}

export function beginDemo(purpose, email, now = Date.now(), code = generateDemoCode()) {
  return {
    purpose, stage: 'challenge', email: maskEmail(email), code,
    expiresAt: now + OTP_DURATION, resendAt: now + RESEND_DELAY,
    flowExpiresAt: now + FLOW_DURATION, attempts: 0, attemptsUntil: now + OTP_DURATION,
  };
}

export function hasChallenge(state, purpose, now = Date.now()) {
  return state?.stage === 'challenge' && state.purpose === purpose && state.flowExpiresAt > now;
}

export function verifyDemo(state, purpose, code, now = Date.now()) {
  if (!hasChallenge(state, purpose, now)) return { error: 'restart', state };
  if (state.expiresAt <= now) return { error: 'expired', state };
  const attempts = state.attemptsUntil > now ? state.attempts : 0;
  if (attempts >= MAX_ATTEMPTS) return { error: 'locked', state };
  if (!/^\d{6}$/.test(code)) return { error: 'incomplete', state };
  if (state.code !== code) {
    return { error: attempts + 1 >= MAX_ATTEMPTS ? 'locked' : 'invalid', state: { ...state, attempts: attempts + 1, attemptsUntil: attempts ? state.attemptsUntil : now + OTP_DURATION } };
  }
  return {
    state: { purpose, stage: purpose === 'register' ? 'registered' : 'grant', email: state.email, expiresAt: now + OTP_DURATION },
  };
}

export function resendDemo(state, purpose, now = Date.now(), code = generateDemoCode(state?.code)) {
  if (!hasChallenge(state, purpose, now)) return { error: 'restart', state };
  if (state.resendAt > now) return { error: 'cooldown', state };
  const attempts = state.attemptsUntil > now ? state.attempts : 0;
  if (attempts >= MAX_ATTEMPTS) return { error: 'locked', state };
  return { state: { ...state, code, attempts, attemptsUntil: attempts ? state.attemptsUntil : now + OTP_DURATION, expiresAt: Math.min(state.flowExpiresAt, now + OTP_DURATION), resendAt: now + RESEND_DELAY } };
}

export function canReset(state, now = Date.now()) {
  return state?.purpose === 'reset' && state.stage === 'grant' && state.expiresAt > now;
}
