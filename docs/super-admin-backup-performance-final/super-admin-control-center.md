# Super Admin Control Center

The new `/admin/control-center` page is a Super Admin-only overview and navigation hub. Its counts are queried from the active database branch scope; branch selection uses the existing backend `BranchScope` query/session behavior. Module links reuse existing CMS routes and permissions rather than introducing parallel CRUD implementations.

The navigation item is explicitly hidden from non-Super Admins, and both route middleware and controller guard authorization. This milestone does **not** implement a new CRUD surface for all 24 requested areas, new bulk operations, or a full operations dashboard.
