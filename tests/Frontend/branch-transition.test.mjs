import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
  BRANCH_REQUEST_TIMEOUT_MS,
} from '../../resources/js/branch.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('branch request has a network deadline independent of the route animation', () => {
  assert.equal(BRANCH_REQUEST_TIMEOUT_MS, 15000);
});

test('branch transition UI includes skip button, target label, server fetch, and reduced-motion support', async () => {
  const [branchJs, pagesCss] = await Promise.all([
    readFile(path.join(root, 'resources/js/branch.js'), 'utf8'),
    readFile(path.join(root, 'resources/css/pages.css'), 'utf8'),
  ]);

  assert.match(branchJs, /Berpindah cabang/);
  assert.match(branchJs, /overlay.dataset.destination = branchId/);
  assert.doesNotMatch(branchJs, /sceneTimer|setInterval/);
  assert.match(branchJs, /data-branch-transition-skip[^>]*>Lewati<\/button>/);
  assert.match(branchJs, /prefers-reduced-motion: reduce/);
  assert.match(branchJs, /fetch\(form\.action/);
  assert.match(branchJs, /overlay\.showModal\(\)/);
  assert.match(branchJs, /controller\.abort\(\)/);
  assert.match(branchJs, /recoverBranch/);
  assert.doesNotMatch(branchJs, /aria-valuenow|wantsFinish/);
  assert.match(branchJs, /BRANCH_SWITCH_NOTICE_KEY/);
  assert.match(pagesCss, /\.branch-transition-overlay/);
  assert.match(pagesCss, /prefers-reduced-motion:no-preference/);
});
