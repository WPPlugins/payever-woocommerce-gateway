<?php

/**
 * @category  Plugins
 * @package   Payever\Plugins
 * @author    payever GmbH <service@payever.de>
 * @copyright 2017-2026 payever GmbH
 * @license   MIT <https://opensource.org/licenses/MIT>
 * @link      https://docs.payever.org/api
 */

namespace Payever\Sdk\Plugins\Base;

use Payever\Sdk\Core\Http\Response;

interface PluginsApiClientInterface
{
    /**
     * @return PluginRegistryInfoProviderInterface
     */
    public function getRegistryInfoProvider();

    /**
     * @return Response
     */
    public function registerPlugin();

    /**
     * @return Response
     */
    public function unregisterPlugin();

    /**
     * @param string $commandId
     * @return Response
     */
    public function acknowledgePluginCommand($commandId);

    /**
     * @param int|null $fromTimestamp
     * @return Response
     */
    public function getCommands($fromTimestamp = null);

    /**
     * Retrieve the latest plugin info for current CMS.
     *
     * @return Response
     */
    public function getLatestPluginVersion();
}
