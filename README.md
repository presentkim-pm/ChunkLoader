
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
  - `/chunkloader` with `Register`, `Unregister`, `Clear`, `List`, `Show` and `Help` subcommands, autocompleted by the client
    ([libcommand](https://github.com/presentkim-pm/libcommand)).
  - The name and aliases of the command and of every subcommand are configurable.
  - Per-player messages (`eng`, `kor`, [libmultilingual](https://github.com/presentkim-pm/libmultilingual)); the
    command description is translated for each player too.
  - The chunk border is shown for 5 seconds after you register (green) or unregister (red) a chunk, and sounds tell the
    result (`feedback-sound` turns them off for the server, and each player can use `/feedbacksound`).
  - `List` is a form for players: pick a chunk to teleport to it or unregister it (after a confirmation). The console
    gets the chat list.
  - `Show` draws the registered chunks around you for 5 seconds.
  - `Clear` asks for a confirmation (a red confirm form for players, `confirm` for the console).
  - A one-time action bar hint is shown the first time a player draws a border or opens the list.
  - The result of `Register`, `Unregister` and `Clear` is a toast in the top right corner of the screen (`toast` in `config.yml`).
  - Optional: also tick the registered chunks (`settings.tick-chunks`).

---

### Installation & Requirements

- **Server**
  - [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) `5.51` or higher (`plugin.yml` `api: [5.51.0]`).
  - PHP `8.4` or higher.
  - No other plugin is needed: the libraries are bundled into the phar.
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

Main command: `/chunkloader <Register | Unregister | Clear | List | Show | Help>` (aliases `cl`, `chunkload`)

| subcommand | aliases       | arguments                                      | description                           |
|:-----------|:--------------|:-----------------------------------------------|:--------------------------------------|
| Register   | `r`, `add`    | \[x\] \[z\] \[world\]                          | Register chunk to chunk loader        |
| Unregister | `u`, `remove` | \[x\] \[z\] \[world\]                          | Unregister chunk from chunk loader    |
| Clear      | `c`           | \[world\] \[confirm\]                          | Unregister all chunks of the world    |
| List       | `l`           | \[world\] \[page\]                             | See chunk loader list of world        |
| Show       | `s`           | \[radius\]                                     | Show the registered chunks around you |
| Help       | `h`           |                                                | List the subcommands you can use      |

- `x` and `z` are chunk coordinates (integers). The omitted arguments are taken from your position and world; the
  console must give them all (`world` is a loaded world name).
- After `Register` / `Unregister` the border of the chunk is shown to you for 5 seconds, and a sound tells if it worked.
- The border is drawn with colored glass along the edge of the chunk (at your height) and as pillars at its corners.
  The real blocks are kept, only your client shows the glass. A chunk that is not loaded is skipped.
- `List` opens a form for a player (20 chunks per page, the nearest first, with previous / next buttons); the buttons
  of a chunk are teleport (needs `chunkloader.cmd.list.teleport`), unregister and cancel.
- `Show [radius]` draws the registered chunks within `radius` chunks (0 to 2, default 1) of you in green.
- `Clear` asks for a confirmation. A player gets a form ("Unregister all N chunks of world?"). From the console, run
  `/chunkloader clear <world> confirm`; without `confirm` it only tells how many chunks would be unregistered.

### Permission

| permission                   | default | description           |
|:-----------------------------|:-------:|:----------------------|
| `chunkloader.cmd`            | OP      | main command          |
| `chunkloader.cmd.register`   | OP      | register subcommand   |
| `chunkloader.cmd.unregister` | OP      | unregister subcommand |
| `chunkloader.cmd.clear`      | OP      | clear subcommand      |
| `chunkloader.cmd.list`       | OP      | list subcommand       |
| `chunkloader.cmd.list.teleport` | OP   | teleport button of the list form |
| `chunkloader.cmd.show`       | OP      | show subcommand       |
| `chunkloader.cmd.help`       | OP      | help subcommand       |

### Configuration

`plugins/ChunkLoader/config.yml` is created on the first start. The messages are in the plugin
(`resources/locale/<lang>.ini`) and use the language of each player.

| key                      | default                                         | description                                         |
|:-------------------------|:------------------------------------------------|:----------------------------------------------------|
| `settings.tick-chunks`   | `false`                                         | tick the registered chunks too (needs the 8 neighbour chunks to be loaded) |
| `feedback-sound`         | `true`                                          | play a sound to the player when a command succeeds or fails |
| `toast`                  | `true`                                          | show the result of `register`, `unregister` and `clear` to a player as a toast in the top right corner of the screen instead of the chat ([toast-utils](https://github.com/presentkim-pm/toast-utils)) |
| `command.name`           | `chunkloader`                                   | name of the main command                            |
| `command.aliases`        | `["cl", "chunkload"]`                           | aliases of the main command                         |
| `command.children.<sub>` | `name` / `aliases` of `register`, `unregister`, `clear`, `list`, `show`, `help` | name and aliases of the subcommands |

#### Upgrading from 4.0.x

- The `lang/` folder of the data folder is not used any more, and `settings.language` is ignored.
- Your `config.yml` keeps working; add `feedback-sound: true` and `toast: true` to it to see (or turn off) the new options.
- A toast needs the toast resource pack, which a server that requires its resource packs (`force_resources: true`) sends to everyone;
  otherwise the result is shown on the action bar. Errors and the list stay in the chat, and the console keeps the chat messages.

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
