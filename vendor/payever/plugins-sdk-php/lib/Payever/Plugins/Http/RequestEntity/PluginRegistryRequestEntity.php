<?php

/**
 * @category  RequestEntity
 * @package   Payever\Plugins
 * @author    payever GmbH <service@payever.de>
 * @copyright 2017-2026 payever GmbH
 * @license   MIT <https://opensource.org/licenses/MIT>
 * @link      https://docs.payever.org/api
 */

namespace Payever\Sdk\Plugins\Http\RequestEntity;

use Payever\Sdk\Core\Enum\ChannelSet;
use Payever\Sdk\Core\Http\RequestEntity;
use Payever\Sdk\Plugins\Enum\PluginCommandNameEnum;

/**
 * @method self setPluginVersion(string $pluginVersion)
 * @method self setCmsVersion(string $cmsVersion)
 * @method self setChannel(string $channel)
 * @method self setHost(string $host)
 * @method self setSupportedCommands(string[] $commands)
 * @method self setCommandEndpoint(string $endpoint)
 * @method self setBusinessIds(string[] $ids)
 */
class PluginRegistryRequestEntity extends RequestEntity
{
    const UNDERSCORE_ON_SERIALIZATION = false;

    /**
     * @required only for registration
     * @var string
     */
    protected $pluginVersion;

    /**
     * @required only for registration
     * @var string
     */
    protected $cmsVersion;

    /**
     * @required
     * @var string
     * @see ChannelSet
     */
    protected $channel;

    /**
     * @required
     * @var string
     */
    protected $host;

    /**
     * @var array
     * @see PluginCommandNameEnum
     */
    protected $supportedCommands;

    /** @var string */
    protected $commandEndpoint;

    /** @var string[] */
    protected $businessIds;

    /**
     * @return array
     */
    public function getRequired()
    {
        return [
            'channel',
            'host',
        ];
    }
}
