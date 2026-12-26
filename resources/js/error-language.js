import { BRANCH_STORAGE_KEY, readPreferredBranch, syncBranchContent } from './branch.js';
import { initLanguage } from './language.js';

syncBranchContent(readPreferredBranch());
window.addEventListener('storage', event => {
  if (event.key !== null && event.key !== BRANCH_STORAGE_KEY) return;
  syncBranchContent(readPreferredBranch());
});
initLanguage();
