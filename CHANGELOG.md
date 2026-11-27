# Changelog

## 4.0.0 (2026-11-27)

The version for PocketMine-MP API 3 is kept on the
[`legacy/pmmp-5.44`](https://github.com/presentkim-pm/chunkloader/tree/legacy/pmmp-5.44) branch.

### ⚠️ Breaking changes
- Rewritten for [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) `5.51` (BedrockProtocol 64,
  Bedrock `1.26.60`) and **PHP 8.4+**.
- Distributed as a phar from GitHub Releases instead of Poggit.
- `libPluginLang` and `libSubcommands` (no longer available) are not used and not required: the plugin has its own
  `lang.ini` loader and a plain PocketMine `Command` with subcommands.
- The per-command `permission` options of `config.yml` are removed (`command.permission`,
  `command.children.<sub>.permission`). The permissions are `chunkloader.cmd` and `chunkloader.cmd.<subcommand>` declared
  in `plugin.yml` (default `op`); change them with a permission plugin.
- `chunkloads.json` is now written as a list of `[chunkX, chunkZ]` pairs, because `World::chunkHash()` changed. The old
  list of int hashes is still read, and rewritten in the new format on the next change.
- The `ChunkLoaderTrait` and the `blugin\chunkloader\command\*` classes are removed. `ChunkLoader::getByWorld()`
  returns `World::chunkHash()` values of the current server.

### ✨ Features
- Optional `settings.tick-chunks` also registers the chunks as ticking chunks (`ChunkTicker`).

### 🔄 Changes
- The chunk list is saved right after every change instead of only when the world unloads or the plugin is disabled.
- The registered chunks are released when their world is unloaded or the plugin is disabled.
- `composer.json` added (used for development, testing and the release build); `plugin.yml` has `src-namespace-prefix`.

### 🐛 Fixes
- The `chunkloader.cmd.clear` permission was missing from `plugin.yml`.
- An invalid `chunkloads.json` no longer throws from an event handler: it is moved to `chunkloads.json.broken` and logged.
