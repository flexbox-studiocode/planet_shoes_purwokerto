# Arsitektur Filter Cabang

Filter backend memakai `BranchScope::activeBranchId()`.

Super Admin dapat memilih:

- `?cabang=purwokerto`
- `?cabang=purbalingga`
- `?cabang=all`

Pilihan disimpan pada session sebagai fallback. Branch admin selalu dipaksa ke `branch_id` miliknya dan tidak dapat mengganti cabang.
