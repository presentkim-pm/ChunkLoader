
<!-- PROJECT BADGES -->
<div align="center">

![Version][version-badge]
[![Stars][stars-badge]][stars-url]
[![License][license-badge]][license-url]

</div>


<!-- PROJECT LOGO -->
<br />
<div align="center">
  <h3>ChunkLoader</h3>
  <p align="center">
    Load the chunk you want all the time!

[Contact to me][author-discord] · [Report a bug][issues-url] · [Request a feature][issues-url]

  </p>
</div>


<!-- ABOUT THE PROJECT -->

### Overview

- **What it does**
  - Lets you register chunks that always stay loaded, even when no player is nearby, using the server's
    `ChunkLoader` API.
  - The registered chunk list is saved as `chunkloads.json` in each world folder.
- **Features**
  - `/chunkloader` with `Register`, `Unregister`, `Clear` and `List` subcommands.
  - The name and aliases of the command and of every subcommand are configurable.
  - Multi-language messages (`eng`, `kor`), editable in `plugins/ChunkLoader/lang/<lang>/lang.ini`.
  - Optional: also tick the registered chunks (`settings.tick-chunks`).

---

### Installation & Requirements

- **Server**
  - [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) `5.51` or higher (`plugin.yml` `api: [5.51.0]`).
  - PHP `8.4` or higher.
  - No other plugin is needed: `libPluginLang` and `libSubcommands` are not required any more.
- **Installation**
  - Download `ChunkLoader.phar` from [GitHub Releases][releases-url] and place it into your server's `plugins` directory.
  - Restart the server; the plugin will load automatically according to `plugin.yml`.
- **Old versions**
  - The version for PocketMine-MP API 3 is kept on the
    [`legacy/pmmp-5.44`](https://github.com/presentkim-pm/chunkloader/tree/legacy/pmmp-5.44) branch (the code of the old
    default branch).
- **Development**
  - `composer install` then `composer test` runs the PHPUnit tests.

---

### Command

Main command: `/chunkloader <Register | Unregister | Clear | List>` (aliases `cl`, `chunkload`)

| subcommand | aliases      | arguments                           | description                        |
|:-----------|:-------------|:------------------------------------|:-----------------------------------|
| Register   | `r`, `add`   | \[chunkX\] \[chunkZ\] \[WorldName\] | Register chunk to chunk loader     |
| Unregister | `u`, `remove` | \[chunkX\] \[chunkZ\] \[WorldName\] | Unregister chunk from chunk loader |
| Clear      | `c`          | \[WorldName\]                       | Clear all chunk loader of world    |
| List       | `l`          | \[WorldName\] \[page\]              | See chunk loader list of world     |

The omitted arguments are taken from your position and world (the console must give them all).

### Permission

| permission                   | default | description           |
|:-----------------------------|:-------:|:----------------------|
| `chunkloader.cmd`            | OP      | main command          |
| `chunkloader.cmd.register`   | OP      | register subcommand   |
| `chunkloader.cmd.unregister` | OP      | unregister subcommand |
| `chunkloader.cmd.clear`      | OP      | clear subcommand      |
| `chunkloader.cmd.list`       | OP      | list subcommand       |

### Configuration

`plugins/ChunkLoader/config.yml` is created on the first start (in the server language if it is `eng` or `kor`).

| key                      | default                                         | description                                         |
|:-------------------------|:------------------------------------------------|:----------------------------------------------------|
| `settings.language`      | server language / `eng`                         | language of the messages                            |
| `settings.tick-chunks`   | `false`                                         | tick the registered chunks too (needs the 8 neighbour chunks to be loaded) |
| `command.name`           | `chunkloader`                                   | name of the main command                            |
| `command.aliases`        | `["cl", "chunkload"]`                           | aliases of the main command                         |
| `command.children.<sub>` | `name` / `aliases` of `register`, `unregister`, `clear`, `list` | name and aliases of the subcommands |

---

### License

Distributed under the **LGPL-3.0 License**. See [LICENSE][license-url] for more information.

-----

[author-discord]: https://discordapp.com/users/345772340279508993

[version-badge]: https://img.shields.io/github/v/release/presentkim-pm/chunkloader?display_name=tag&style=for-the-badge&label=VERSION

[stars-badge]: https://img.shields.io/github/stars/presentkim-pm/chunkloader.svg?style=for-the-badge

[license-badge]: https://img.shields.io/github/license/presentkim-pm/chunkloader.svg?style=for-the-badge

[stars-url]: https://github.com/presentkim-pm/chunkloader/stargazers

[releases-url]: https://github.com/presentkim-pm/chunkloader/releases

[issues-url]: https://github.com/presentkim-pm/chunkloader/issues

[license-url]: https://github.com/presentkim-pm/chunkloader/blob/main/LICENSE
