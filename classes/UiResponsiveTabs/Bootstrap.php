<?php

namespace UiResponsiveTabs;

use Elgg\DefaultPluginBootstrap;

/**
 * Plugin bootstrap.
 */
class Bootstrap extends DefaultPluginBootstrap {

	/**
	 * {@inheritdoc}
	 */
	public function init() {
		// Responsive tabs behaviour previously shipped as an elgg.js extension.
		// In Elgg 7 client modules load through the importmap, so the ES module
		// is imported globally here instead.
		\elgg_import_esm('elements/navigation/tabs');
	}
}
