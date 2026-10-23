<?php

/**
 * @category  Enum
 * @package   Payever\Plugins
 * @author    payever GmbH <service@payever.de>
 * @copyright 2017-2026 payever GmbH
 * @license   MIT <https://opensource.org/licenses/MIT>
 * @link      https://docs.payever.org/api
 */

namespace Payever\Sdk\Plugins\Enum;

use Payever\Sdk\Core\Base\EnumerableConstants;

class PluginCommandNameEnum extends EnumerableConstants
{
    const SET_SANDBOX_HOST = 'set-sandbox-host';

    const SET_LIVE_HOST = 'set-live-host';

    const SET_COMMAND_POLLING_DELAY = 'set-command-polling-delay';

    const NOTIFY_NEW_PLUGIN_VERSION = 'notify-new-plugin-version';

    const SET_API_VERSION = 'set-api-version';
}
