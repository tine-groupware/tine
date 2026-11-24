<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @subpackage  views
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2019 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */
?><?xml version="1.0" encoding="utf-8"?>
<Autodiscover xmlns="http://schemas.microsoft.com/exchange/autodiscover/responseschema/2006">
    <Response xmlns="<?php echo htmlspecialchars((string) $this->schema, ENT_XML1 | ENT_QUOTES, 'UTF-8');?>">
        <?php if ($this->email) {?>
            <User>
                <DisplayName><?php echo htmlspecialchars((string) $this->email, ENT_XML1 | ENT_QUOTES, 'UTF-8');?></DisplayName>
                <EMailAddress><?php echo htmlspecialchars((string) $this->email, ENT_XML1 | ENT_QUOTES, 'UTF-8');?></EMailAddress>
            </User>
        <?php }?>
        <Action>
            <Settings>
                <Server>
                    <Type>MobileSync</Type>
                    <Url><?php echo htmlspecialchars((string) $this->url, ENT_XML1 | ENT_QUOTES, 'UTF-8');?></Url>
                    <Name><?php echo htmlspecialchars((string) $this->serverName, ENT_XML1 | ENT_QUOTES, 'UTF-8');?></Name>
                </Server>
            </Settings>
        </Action>
        <?php echo $this->account; ?>
    </Response>
</Autodiscover>