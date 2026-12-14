# Changelog

All notable changes to this project are documented in this file. The format is
based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
Releases before 1.3.1 are described in the
[GitHub releases and tags](https://github.com/vaslv/laravel-settings/tags).

## [1.3.1] - 2026-12-14

### Changed

- Development: Pint is raised to `^1.32.2` (earlier versions are affected by
  GHSA-x3fj-vxgr-g763); the CI test matrix installs without Pint, and the
  deprecated `cacheResult` option is dropped from `phpunit.xml.dist`.
  Nothing changes for consumers.

[1.3.1]: https://github.com/vaslv/laravel-settings/compare/1.3.0...1.3.1
