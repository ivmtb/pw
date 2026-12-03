# Database seed

Put one database dump here (`*.sql` or `*.sql.gz`). On first start, when the database
has no tables, the container imports it. It is ignored once the database has tables.

Export it from DDEV:

    ddev export-db -f docker/seed/seed.sql.gz

The dump contains user password hashes. They only work with the same `USER_AUTH_SALT`
and `TABLE_SALT` as the environment it came from. See DEPLOY.md.
