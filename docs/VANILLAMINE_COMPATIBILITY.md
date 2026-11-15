# HCF + VanillaMine 5.48.4 (PR #8)

This is an **in-progress** migration of the HCF plugin, not a claim that VanillaMine has full RyzeMP API compatibility. Do not merge or use this PR on a production faction server before the hopper transfer security gap is closed.

## Dependencies
- Runtime: VanillaMine/VanillaMine GitLab release tag `5.48.4`, commit `6e7e176f253db75bdee87483d9efac8818cf3c49`.
- Composer uses `pocketmine/pocketmine-mp:5.48.4` in `require-dev`, a pinned `package` source pointing to GitLab and a committed `composer.lock`. Using a package repository avoids GitLab's HTTP 429 response when Composer scans the entire repository.
- CI obtains the official VanillaMine 5.48.4 PHAR and validates its release SHA256 before native tests.
- InvMenu: keep `RyzeCompany/InvMenu`, pinned to `401777692414cb7849e0ef9e03327673e2d43c7b`, shaded during PHAR build. Its Composer package depends on RyzeMP, therefore this branch checks out its source directly rather than installing that Composer package. This retains the existing virtual-menu transaction and navigation behavior.
- Commando: embed `CortexPE/Commando` at `fc4e9e5199267118eff59763807682e69bcab812` under an HCF-only namespace. The original server-provided, RyzeMP-specific Commando and `pocketmine\command\CommandMetadata` are no longer required.
- VanillaMine's `ParameterizedCommand` and `CommandParameter` drive the native AvailableCommandsPacket mapping, retaining the HCF command catalogue. VanillaMine does not provide RyzeMP's per-protocol CommandMetadata.
- Touch controls read input mode from `PlayerAuthInputPacket` since VanillaMine has no RyzeMP AntiCheatManager input timeline.
- The shop's 184 Java catalogue items resolve with VanillaMine's StringToItemParser and obtainable VanillaBlocks fallback; do not manufacture surrogate items.

## Blocking security issue: hopper transfers
VanillaMine 5.48.4 **does not provide** `pocketmine\event\inventory\HopperTransferItemEvent` or an equivalent cancellable hook for container-to-container hopper transfers. Its `pocketmine\block\Hopper` and `ItemTransfer` manipulate inventory slots directly. HCF previously used that event to forbid:
- transfers between hopper and inventories across forbidden faction or subclaim borders;
- insertion/extraction via hopper into SQL-mirrored AirDrop inventories.

HCF **intentionally disables** both hopper-to-inventory protection handlers using `@notHandler` and a hardcoded `HardCoreFactions::HOPPER_TRANSFER_PROTECTION_ENABLED = false` gate. This stays disabled even if an experimental event class appears. The server logs a warning on enable. VanillaMine's own hopper item movement is unchanged. The separate `BlockItemPickupEvent` protection for dropped claim-selection tools remains enabled, but it **does not restore cross-claim or AirDrop hopper protection**. There is no safe general plugin-side substitution. Upstream VanillaMine needs a cancellable transfer event, or a separately tested server hook, before deploying this migration with player worlds/faction claims.

Do not remove the warning, imply that @notHandler still enforces hopper protection, or merge based solely on green PHP/CI checks.

## Further production checks
- Real-client Bedrock 1.26.40 and 1.26.60 touchscreen pearls/potions, healing, cooldown and anti-duplicate behavior.
- Same-container GUI navigation, ability pagination, shop transactions, persistent SQL data and inventory round-trips after restart.
- World and faction protection, especially hopper/piston/containers after the missing API is restored.
- The CI includes portable tests, native tests against the VanillaMine release, official-PHAR boot smoke, and SHA256 validation. Passing tests verify only what is covered by those tests.

## Requested release gate
Do **not** re-enable the two HCF hopper handlers just because a class with the expected name is present. Re-enable them only in a separately reviewed change after (1) an official VanillaMine Composer API release includes the event, (2) a matching official VanillaMine PHAR release dispatches it on hopper-to-container and container-to-hopper movements, and (3) regression tests prove that cancelling transfers preserves both inventories without lost or duplicated items. This PR does not modify VanillaMine.
