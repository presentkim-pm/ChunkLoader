# Changelog

## 4.3.1 (2026-12-05)

### 🐛 Fixes
- A phar built without the toast pack of toast-utils still enables, with a warning, and shows the results on the action
  bar.
- The phar includes the toast resource pack of toast-utils again (fixed in the plugin builder), so the results are shown
  as toasts instead of falling back to the action bar.

## 4.3.0 (2026-12-02)

### ✨ Features
- The result of `register`, `unregister` (also from the list) and `clear` is shown to a player as a toast in the top right
  corner of the screen with [toast-utils](https://github.com/presentkim-pm/toast-utils) 1.0, instead of the chat message. A
  server that does not require the toast pack shows it on the action bar, and the first-use hint waits until it is gone.
  Errors, the list and the console output stay in the chat.
- `toast` in `config.yml` (default `true`): `false` keeps the chat messages as before. A `config.yml` without the key uses `true`.

## 4.2.0 (2026-12-02)

### ✨ Features
- `/chunkloader list` is a form for players, the nearest chunks first with previous / next page buttons. Pick a chunk to
  teleport to it (new permission `chunkloader.cmd.list.teleport`, default OP), unregister it (after a confirmation form)
  or cancel. The console keeps the chat list.
- `/chunkloader show [radius]` draws the registered chunks within `radius` chunks (0 to 2, default 1) around the player
  for 5 seconds (new permission `chunkloader.cmd.show`, default OP).
- `/chunkloader help` lists the subcommands the sender can use (new permission `chunkloader.cmd.help`, default OP), and the
  subcommand descriptions are translated (`libcommand` `3.2`).
- Players can turn the feedback sounds off or down with `/feedbacksound` (registered by `play-sound-utils` `4.2`).
- A one-time action bar hint is shown the first time a player draws a border or opens the list.

### 🔄 Changes
- The chunk border is drawn with colored glass (`BlockPreview` of selection-visualize-utils) instead of a structure block
  box: green after registering and red after unregistering. The real blocks are kept.
- The confirmation of `clear` is a dangerous `BaseConfirmForm` (red confirm button) that plays the warn sound when it opens
  and the dispose sound when the chunks are cleared.
- The world parameters have a display name in the usage, and a wrong argument is pointed out in the usage message.
- Config values are read with [presentkim/config-reader](https://github.com/presentkim-pm/config-reader): invalid values now
  log a warning with the full key and fall back to the default. A single string is accepted as a one-item `aliases` list.
- Requires `presentkim/libcommand` `^3.2`, `play-sound-utils` `^4.2` and `closure-form-utils` `^2.1`.

## 4.1.0 (2026-12-01)

### ⚠️ Breaking changes
- The messages are now per player (the language of the player's client; the server language for the console) and come from
  `resources/locale/<lang>.ini` inside the plugin ([libmultilingual](https://github.com/presentkim-pm/libmultilingual)).
  The `lang/<lang>/lang.ini` files in the data folder are no longer read, so edits of them are lost; the `lang/` folder
  can be deleted. `settings.language` of `config.yml` is ignored.
- The per-language `config.yml` is merged into one `resources/config.yml`. An existing `config.yml` keeps working as
  it is (`settings.tick-chunks` and `command.*` are read as before); the new `feedback-sound` key defaults to `true`
  when missing. The comments of a config created before are not updated.
- The invalid argument messages of the command are the ones of [libcommand](https://github.com/presentkim-pm/libcommand),
  and a wrong command shows `Usage: ...`. The arguments are checked by type: `x`/`z` must be integers, `world` must be a
  loaded world, `page` must be at least 1.
- `clear` asks for a confirmation. A player gets a form; the console must add `confirm`:
  `/chunkloader clear <world> confirm` (without it, it only tells how many chunks would be unregistered).
- Removed `ChunkLoader::getLanguage()`, `PluginLang`, `SubcommandResolver` and `CommandArgumentException`.

### ✨ Features
- The command is built with libcommand `^3.1`: `register`, `unregister`, `clear` and `list` (with their configured names
  and aliases) and their `x`, `z`, `world` and `page` arguments are autocompleted by the client, and the command
  description is translated for each player. Names, aliases and permissions (`chunkloader.cmd.*`) are unchanged.
- After `register` / `unregister` by a player, the border of the chunk is shown for 5 seconds
  ([selection-visualize-utils](https://github.com/presentkim-pm/selection-visualize-utils)). The library draws one style
  only, so the two are told apart by the message and the sound.
- Sounds tell the result of the commands: `FeedbackSounds::confirm()` on success and `FeedbackSounds::error()` on failure
  ([play-sound-utils](https://github.com/presentkim-pm/play-sound-utils)). Turn them off with `feedback-sound: false`.
- Korean messages are rewritten and use the right particles (`{%0:은/는}`).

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
