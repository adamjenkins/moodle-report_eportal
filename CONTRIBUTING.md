# Contributing

Issues and pull requests are welcome at
https://github.com/adamjenkins/moodle-report_eportal.

- Follow the Moodle coding style (https://moodledev.io/general/development/policies/codingstyle).
- Add or update PHPUnit and Behat tests with each change. Run them with
  [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/), as the GitHub Actions
  workflow in `.github/workflows/ci.yml` does, or from a Moodle 5.3 checkout with the plugin in
  `public/report/eportal`.
- A bug fix comes with a test that fails without the fix.
- This repository ships English strings only (`lang/en`). Japanese and other translations are
  maintained outside the repository and are contributed through AMOS
  (https://lang.moodle.org/).
- Report security problems privately, not in issues: see [SECURITY.md](SECURITY.md).

---

# 貢献について

不具合の報告（Issue）とプルリクエストを歓迎します：
https://github.com/adamjenkins/moodle-report_eportal

- Moodle のコーディングスタイル（https://moodledev.io/general/development/policies/codingstyle）に
  従ってください。
- 変更には PHPUnit と Behat のテストを追加・更新してください。テストは
  [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) で実行するか（`.github/workflows/ci.yml`
  の GitHub Actions と同じ方法）、プラグインを `public/report/eportal` に置いた Moodle 5.3 で
  実行します。
- 不具合の修正には、修正前には失敗するテストを付けてください。
- このリポジトリには英語の言語ファイル（`lang/en`）だけが含まれます。日本語などの翻訳は
  リポジトリの外で管理しており、AMOS（https://lang.moodle.org/）を通じて提供します。
- セキュリティ上の問題は Issue ではなく非公開で報告してください：[SECURITY.md](SECURITY.md) を参照。
