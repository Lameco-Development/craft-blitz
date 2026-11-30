<?php

namespace verbb\navigation;

use craft\base\Plugin;

/**
 * Stand-in for Navigation's plugin class, which is not a dependency of this plugin.
 */
class Navigation extends Plugin
{
    public static ?self $plugin = null;
}
