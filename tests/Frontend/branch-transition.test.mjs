import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
  BRANCH_TRANSITION_MAX_MS,
  BRANCH_TRANSITION_DEFAULT_MS,
  BRANCH_SPORT_SCENES,
} from '../../resources/js/branch.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('branch transition duration is strictly capped at 7 seconds and includes all 4 sport scenes', () => {
  assert.equal(BRANCH_TRANSITION_MAX_MS, 7000);
  assert.ok(BRANCH_TRANSITION_DEFAULT_MS <= BRANCH_TRANSITION_MAX_MS);

  const labels = BRANCH_SPORT_SCENES.map(s => s.label);
  assert.deepEqual(labels, ['Jogging', 'Sepak Bola', 'Basket', 'Badminton']);
  for (const scene of BRANCH_SPORT_SCENES) {
    assert.match(scene.svg, /^<svg\b/);
  }
});

test('branch transition UI includes skip button, target label, server fetch, and reduced-motion support', async () => {
  const [branchJs, pagesCss] = await Promise.all([
    readFile(path.join(root, 'resources/js/branch.js'), 'utf8'),
    readFile(path.join(root, 'resources/css/pages.css'), 'utf8'),
  ]);

  assert.match(branchJs, /Berpindah cabang/);
  assert.match(branchJs, /data-branch-transition-skip[^>]*>Lewati<\/button>/);
  assert.match(branchJs, /prefers-reduced-motion: reduce/);
  assert.match(branchJs, /fetch\(form\.action/);
  assert.match(branchJs, /BRANCH_SWITCH_NOTICE_KEY/);
  assert.match(pagesCss, /\.branch-transition-overlay/);
  assert.match(pagesCss, /prefers-reduced-motion:reduce/);
});
