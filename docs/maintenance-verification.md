# Maintenance verification

The alpha.34 maintenance work preserves the specification archived in `docs/intial-spec/`. The packaged app is tested with fictional accounts and records on Nextcloud 34.0.4 and MariaDB 11.8.9. Browser and recovery checks are recorded on the pull requests that deliver each increment.

| Issue | Package SHA-256 | Additional local checks |
| --- | --- | --- |
| [#103](https://github.com/utrost/Nextcloud-Stammbaum/issues/103) | `c968a98d59115d127cef02ccccbfeec7f19ae1b5a0aada287d4fc761001107f2` | Browser and Node checks covered malformed failures, private downloads, CSRF, expired sessions, and unexpected error logging. |
| [#104](https://github.com/utrost/Nextcloud-Stammbaum/issues/104) | `ffb2f7848bf552e95548108577ddde2e1f4d4e70580095d477b94427ab925f74` | English and German conflict journeys passed on the feature candidate. A Node check inspects catalog keys before JavaScript can discard duplicates. |
| [#105](https://github.com/utrost/Nextcloud-Stammbaum/issues/105) | `e0ac4ee3cf8a3ecf8b3398f892753a9f3f8b84819027c2190469ae39474e9c1c` | The role and visibility matrix exercises gallery, detail, originals, previews, export and integration review with the same fictional records. |
| [#106](https://github.com/utrost/Nextcloud-Stammbaum/issues/106) | `1e54f7f86757ce3956bbecb40d02a396283631ad007ad713c4f730626da79db4` | The browser navigation suite includes a delayed cross-tree response after the next tree is already visible. |
| [#107](https://github.com/utrost/Nextcloud-Stammbaum/issues/107) | `e2c59016a9622e8800371d8ca7e72b3dfebf34c0e9d751ae884d7166bd16bddc` | The Calendar and Tasks journeys exercise collection eligibility, paging and separate write reviews. |
| [#108](https://github.com/utrost/Nextcloud-Stammbaum/issues/108) | `3a21b07c5ff54e4ce54967a497145f53df6595e76f31beefe98e2bcaa73f4685` | The same 25-item gallery fell from 104 to 8 MariaDB SELECTs. All 15 focused browser checks passed on the media candidate, including matching, crops, trash and unchanged originals. |
| [#109](https://github.com/utrost/Nextcloud-Stammbaum/issues/109) | `a438cd748552ac1669c77c9c19af8b89b4583c4a920e70fdbcef8e716b195763` | PHP checks compared normalized plans, preservation and diagnostics across four import profiles. Export bytes and fidelity reports matched the baseline hashes. |
| [#110](https://github.com/utrost/Nextcloud-Stammbaum/issues/110) | `88a1405f4eef8a7330293bb39d275c03439a06e886b711d16364cb02e5acd253` | The browser suite checks the current screenshot baselines and narrow layouts. |
| [#111](https://github.com/utrost/Nextcloud-Stammbaum/issues/111) | `88a1405f4eef8a7330293bb39d275c03439a06e886b711d16364cb02e5acd253` | The package and two disposable test jobs use one checksum-verified runtime archive. |
