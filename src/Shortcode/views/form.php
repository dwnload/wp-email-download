<?php

declare(strict_types=1);

use Dwnload\WpEmailDownload\Api\Api;
use Dwnload\WpEmailDownload\Api\Mailchimp;
use Dwnload\WpEmailDownload\RestApi\SubscriptionController;
use Dwnload\WpEmailDownload\Shortcode\Handler;

if (!($this instanceof Handler)) {
    wp_die(__('Cheatin&#8217; uh?', 'default')); // phpcs:ignore
}

// phpcs:disable Generic.WhiteSpace.ScopeIndent.Incorrect
$api ??= new Api();
$field_id = wp_unique_id('EmailDownload__field-email-');
?>
<div class="EmailDownload__wrapper clearfix">
    <section>

        <div class="EmailDownload__inner">

            <div class="EmailDownload__notice" role="status" aria-live="polite" style="display: none"><p></p></div>

            <form class="EmailDownload__form"
                  action="" method="post" autocomplete="off">

                <div class="EmailDownload__group">
                    <input name="email" class="EmailDownload__input" id="<?php echo esc_attr($field_id); ?>"
                           onfocus="if ( this.placeholder === 'Email Address') { this.placeholder = ''; }"
                           onblur="if ( this.placeholder === '' ) { this.placeholder = 'Email Address'; }"
                           onkeyup="this.setAttribute('value', this.value);"
                           type="email"
                           autocomplete="email"
                           placeholder="Email Address"
                           value=""
                           required
                           data-1p-ignore>
                    <label for="<?php echo esc_attr($field_id); ?>" class="EmailDownload__label">Enter your email
                        address</label>
                    <div class="EmailDownload__description">Enter the email address you used to signup for my mailing
                        list.
                    </div>
                </div>

                <?php
                wp_nonce_field('wp_rest'); ?>

                <input name="<?php
                echo Mailchimp::LIST_ID; ?>"
                       type="hidden"
                       value="<?php
                       echo $api->encrypt($this->getAttribute(Handler::ATTRIBUTE_LIST_ID)); ?>">

                <input name="<?php
                echo SubscriptionController::DOWNLOAD_KEY; ?>"
                       type="hidden"
                       value="<?php
                       echo $api->encrypt($api->buildDataForFieldId(
                           $this->getAttribute(Handler::ATTRIBUTE_FILE),
                           $this->getAttribute(Handler::ATTRIBUTE_LIST_ID)
                       )); ?>">

                <button class="EmailDownload__button">
                    Download
                </button>
            </form>
        </div>
    </section>
</div>
