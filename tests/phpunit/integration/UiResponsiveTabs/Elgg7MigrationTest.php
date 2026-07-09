<?php

namespace UiResponsiveTabs;

use Elgg\IntegrationTestCase;

/**
 * Regression guards for the Elgg 6.x -> 7.x migration of ui_responsive_tabs.
 *
 * These pin the behaviours that the migration commits changed, so a future
 * refactor cannot silently revert them:
 *
 *   - 7d1d47d: the responsive-tabs JS became an ES module (tabs.mjs) loaded
 *     through the Elgg 7 importmap via Bootstrap::init() -> elgg_import_esm(),
 *     replacing the old elgg.js view extension.
 *   - 38d593b1: the stylesheet dropped its SCSS/CSS-Crush source in favour of
 *     native CSS custom properties on :root consumed with var().
 *   - ec85069: composer.json dropped its `version` field (it shadows the git
 *     tag at install time).
 */
class Elgg7MigrationTest extends IntegrationTestCase {

	public function up() {}

	public function down() {}

	/**
	 * @return string
	 */
	public function getPluginID(): string {
		return 'ui_responsive_tabs';
	}

	/**
	 * Regression for 7d1d47d: Bootstrap::init() must register the tabs module
	 * into the importmap. Before the fix the behaviour rode on an elgg.js view
	 * extension and no module was imported.
	 *
	 * @return void
	 */
	public function testBootstrapImportsTabsEsmModule(): void {
		$imports = _elgg_services()->esm->getImports();
		$this->assertContains(
			'elements/navigation/tabs',
			$imports,
			'Bootstrap::init() should import the tabs ES module into the Elgg 7 importmap via elgg_import_esm()'
		);
	}

	/**
	 * Regression for 7d1d47d: the tabs.mjs view must actually resolve to a URL
	 * inside the rendered importmap, so the imported module is loadable.
	 *
	 * @return void
	 */
	public function testTabsMjsResolvesInImportMap(): void {
		$data = _elgg_services()->esm->getImportMapData();
		$this->assertArrayHasKey('imports', $data);
		$this->assertArrayHasKey(
			'elements/navigation/tabs',
			$data['imports'],
			'The elements/navigation/tabs.mjs view should be registered as an importmap entry on Elgg 7'
		);
		$this->assertNotEmpty(
			$data['imports']['elements/navigation/tabs'],
			'The tabs module importmap entry should resolve to a non-empty URL'
		);
	}

	/**
	 * Regression for 7d1d47d: the tabs behaviour is no longer injected into
	 * elgg.js. The plugin's view_extensions must extend only the CSS view and
	 * must not (re)introduce an elgg.js extension.
	 *
	 * @return void
	 */
	public function testViewExtensionsRegisterOnlyCss(): void {
		$plugin = elgg_get_plugin_from_id('ui_responsive_tabs');
		$this->assertNotNull($plugin);

		$extensions = $plugin->getStaticConfig('view_extensions', []);
		$this->assertIsArray($extensions);
		$this->assertArrayHasKey(
			'elements/components.css',
			$extensions,
			'tabs.css should extend elements/components.css'
		);
		$this->assertArrayNotHasKey(
			'elgg.js',
			$extensions,
			'Elgg 7 must not extend elgg.js — the tabs behaviour loads via the importmap'
		);

		// No extension target anywhere should be elgg.js.
		foreach (array_keys($extensions) as $target) {
			$this->assertStringNotContainsString(
				'elgg.js',
				(string) $target,
				'No view_extensions target should reference elgg.js on Elgg 7'
			);
		}
	}

	/**
	 * Regression for 7d1d47d: rendering elgg.js must NOT contain the tabs
	 * payload. This is the inverse of the pre-migration behaviour.
	 *
	 * @return void
	 */
	public function testElggJsDoesNotContainTabsPayload(): void {
		$elggJs = elgg_view('elgg.js');
		$this->assertIsString($elggJs);
		$this->assertStringNotContainsString(
			'elgg-tabs',
			$elggJs,
			'elgg.js must not carry the tabs behaviour on Elgg 7 — it loads as an ES module via the importmap'
		);
	}

	/**
	 * Regression for 38d593b1: tabs.css must declare native CSS custom
	 * properties on :root and consume them with var(); no SCSS $variables or
	 * CSS-Crush directives may survive.
	 *
	 * @return void
	 */
	public function testTabsCssUsesNativeCustomProperties(): void {
		$css = elgg_view('elements/navigation/tabs.css');
		$this->assertIsString($css);

		$this->assertStringContainsString(
			'--tabs-border-color',
			$css,
			'tabs.css should define the --tabs-border-color custom property on :root'
		);
		$this->assertStringContainsString(
			'--tabs-selected-background-color',
			$css,
			'tabs.css should define the --tabs-selected-background-color custom property'
		);
		$this->assertStringContainsString(
			'var(--tabs-border-color)',
			$css,
			'tabs.css should consume its custom properties with var()'
		);

		// No leftover SCSS variables or CSS-Crush directives.
		$this->assertDoesNotMatchRegularExpression(
			'/\$[a-zA-Z_][\w-]*\s*:/',
			$css,
			'tabs.css should contain no SCSS $variable declarations'
		);
		$this->assertStringNotContainsString(
			'@import',
			$css,
			'tabs.css should contain no CSS-Crush @import directives'
		);
	}

	/**
	 * Key behaviour: the plugin exists to collapse tabs on narrow viewports.
	 * The responsive @media block that drives the collapse/expand must render.
	 *
	 * @return void
	 */
	public function testTabsCssHasResponsiveCollapseBlock(): void {
		$css = elgg_view('elements/navigation/tabs.css');
		$this->assertStringContainsString(
			'@media (max-width: 766px)',
			$css,
			'tabs.css should ship the narrow-viewport @media block'
		);
		$this->assertStringContainsString(
			'.elgg-tabs.elgg-state-active > li',
			$css,
			'the active-state rule that reveals all tabs on narrow viewports should be present'
		);
	}

	/**
	 * Regression for ec85069: composer.json must not carry a `version` field —
	 * it shadows the git tag at install time.
	 *
	 * @return void
	 */
	public function testComposerJsonHasNoVersionField(): void {
		$plugin = elgg_get_plugin_from_id('ui_responsive_tabs');
		$this->assertNotNull($plugin);

		$composerPath = $plugin->getPath() . 'composer.json';
		$this->assertFileExists($composerPath);

		$composer = json_decode((string) file_get_contents($composerPath), true);
		$this->assertIsArray($composer, 'composer.json should be valid JSON');
		$this->assertArrayNotHasKey(
			'version',
			$composer,
			'composer.json must not define a `version` field — it shadows the git tag'
		);
	}
}
