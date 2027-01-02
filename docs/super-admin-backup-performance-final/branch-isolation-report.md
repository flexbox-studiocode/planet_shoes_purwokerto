# Branch isolation report

The Control Center selects its active branch through the existing `BranchScope` service and scopes branch-owned count queries in SQL when the table has a `branch_id`. A null active branch is the Super Admin all-branches view. Non-Super Admins receive 403 at the Control Center endpoint; the sidebar link is hidden for them.

Existing module pages and mutation endpoints were not replaced. This change does not constitute a complete cross-module branch-isolation audit. Automated regression coverage added here checks Super Admin access and branch-admin denial for the Control Center only.
