<?php

/**
 * @category  ResponseEntity
 * @package   Payever\Plugins
 * @author    payever GmbH <service@payever.de>
 * @copyright 2017-2026 payever GmbH
 * @license   MIT <https://opensource.org/licenses/MIT>
 * @link      https://docs.payever.org/api
 */

namespace Payever\Sdk\Plugins\Http\ResponseEntity;

use Payever\Sdk\Core\Http\ResponseEntity;

/**
 * @method string getFilename()
 * @method string getVersion()
 * @method \DateTime getCreatedAt()
 * @method string getMinCmsVersion()
 * @method string getMaxCmsVersion()
 *
 * @SuppressWarnings(PHPMD.MissingImport)
 */
class PluginVersionResponseEntity extends ResponseEntity
{
    /** @var string */
    protected $filename;

    /** @var string */
    protected $version;

    /** @var \DateTime */
    protected $createdAt;

    /** @var string */
    protected $minCmsVersion;

    /** @var string */
    protected $maxCmsVersion;

    /**
     * @param string $createdAt
     *
     * @throws \Exception
     *
     * @return $this
     */
    public function setCreatedAt($createdAt)
    {
        $this->createdAt = new \DateTime($createdAt);

        return $this;
    }
}
