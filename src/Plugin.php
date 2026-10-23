<?php

namespace intention\environmentusergroups;

/**
 * The Project Config component must be configured at application bootstrap,
 * before Craft registers its config listeners. Plugin init() is too late.
 */
class Plugin extends \craft\base\Plugin
{
}
