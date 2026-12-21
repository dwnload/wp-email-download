<?php

declare(strict_types=1);

namespace Dwnload\WpEmailDownload\RestApi;

use Dwnload\WpEmailDownload\Admin\Settings;
use Dwnload\WpEmailDownload\Api\ApiFactory;
use Dwnload\WpEmailDownload\Api\Mailchimp;
use Dwnload\WpEmailDownload\EmailDownload;
use Dwnload\WpSettingsApi\Api\Options;
use TheFrosty\WpUtilities\RestApi\Http\RegisterPostRoute;
use Throwable;
use WP_Error;
use WP_Http;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use function apply_filters;
use function array_filter;
use function array_values;
use function check_ajax_referer;
use function count;
use function do_action;
use function is_array;
use function is_int;
use function is_string;
use function wp_doing_ajax;
use function wp_is_rest_endpoint;
use function wp_verify_nonce;

/**
 * Class SubscriptionController
 * @package Dwnload\WpEmailDownload\Api
 */
class SubscriptionController extends RegisterPostRoute
{

    use ApiFactory;

    public const string ROUTE_PREFIX = '/user/';
    public const string ROUTE_REQUIRED_FIELD = 'email';
    public const string DOWNLOAD_KEY = 'file_id';

    /**
     * Registers a REST API route.
     * @param WP_REST_Server $server
     */
    public function initializeRoute(WP_REST_Server $server): void
    {
        $this->registerRoute(
            EmailDownload::ROUTE_NAMESPACE,
            self::ROUTE_PREFIX . "(?P<" . self::ROUTE_REQUIRED_FIELD . ">\S+)",
            [$this, 'validateUserEmailSubscription'],
            [
                // Public route: visitors are logged out; the nonce, rate limit and Mailchimp check apply.
                self::ARG_PERMISSION_CALLBACK => '__return_true',
                'args' => [
                    self::ROUTE_REQUIRED_FIELD => [
                        'required' => true,
                        'sanitize_callback' => 'sanitize_email',
                        'validate_callback' => function ($value): bool {
                            return $this->api->isValidEmail($value);
                        },
                    ],
                ],
            ]
        );
    }

    /**
     * Parse the rest request and return our response(s).
     * @param WP_REST_Request $request
     * @return WP_Error|WP_REST_Response
     */
    public function validateUserEmailSubscription(WP_REST_Request $request): WP_Error|WP_REST_Response
    {
        if (
            (wp_doing_ajax() && !check_ajax_referer('wp_rest', false, false)) ||
            (wp_is_rest_endpoint() && !wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest'))
        ) {
            return rest_ensure_response(
                new WP_Error(
                    'nonce_error',
                    'A valid nonce key is required, please try again.',
                    ['status' => WP_Http::UNAUTHORIZED]
                )
            );
        }

        $data = [
            'success' => false,
            'date' => date('Y-m-d H:i:s'),
        ];

        // Required parameters (though the 'email' field is required by the route).
        if (
            empty($request->get_param(self::ROUTE_REQUIRED_FIELD)) ||
            empty($request->get_param(Mailchimp::LIST_ID))
        ) {
            return rest_ensure_response(
                new WP_Error(
                    'missing_params',
                    'One or more parameters are missing from this request.',
                    ['status' => WP_Http::OK]
                )
            );
        }

        // This is here for extra protection (not for users) Admins should have their keys set!
        $api_key = Options::getOption(Mailchimp::SETTING_API_KEY, Settings::SECTION_MAILCHIMP);
        if (empty($api_key)) {
            return rest_ensure_response(
                new WP_Error(
                    'missing_api_key',
                    'A MailChimp API Key is required to complete this request.',
                    ['status' => WP_Http::OK]
                )
            );
        }

        // Count submissions.
        if (!$this->canSubmitForm(time())) {
            return rest_ensure_response(
                new WP_Error(
                    'submission_error',
                    'Form submission exceeded. Please try again in an hour.',
                    ['status' => WP_Http::OK]
                )
            );
        }

        try {
            $chimp = new MailChimp($api_key);
            $list_id = $this->api->decrypt((string)$request->get_param(Mailchimp::LIST_ID));
            // The file must have been rendered for this list (see Api::buildDataForFieldId()).
            if (!is_string($list_id) || !$this->api->isFileForList($request, $list_id)) {
                return rest_ensure_response(
                    new WP_Error(
                        'invalid_params',
                        'The form is invalid, please reload the page and try again.',
                        ['status' => WP_Http::BAD_REQUEST]
                    )
                );
            }

            $email_address = sanitize_email($request->get_param(self::ROUTE_REQUIRED_FIELD));
            $subscriber = $chimp->subscriberHash($email_address);
            $response = $chimp->get("lists/$list_id/members/$subscriber");

            /**
             * The members endpoint also returns unsubscribed, cleaned (bounced), pending (unconfirmed) and
             * archived contacts, so only allow the statuses that mean "on the list".
             * @param string[] $statuses Allowed Mailchimp member statuses. Default `['subscribed']`.
             * @param string $list_id The Mailchimp list ID.
             */
            $allowed_statuses = (array)apply_filters(
                'email_download_allowed_member_statuses',
                ['subscribed'],
                $list_id
            );

            // User is subscribed, send them the download!
            if (
                $chimp->success() &&
                isset($response['id']) &&
                in_array($response['status'] ?? '', $allowed_statuses, true)
            ) {
                $file_id = $this->api->getFileIdFromRequest($request);
                $file_url = $this->api->getDecryptFileIdAttachmentUrl($request);
                if ($file_url !== '') {
                    $data['success'] = true;
                    $data['url'] = $this->api->buildDownloadRestUrl(
                        $email_address,
                        $subscriber,
                        $file_url,
                        $file_id
                    );
                }
            } else {
                // @todo Make this an option from the settings page.
                $data['message'] = 'It seems you\'re not subscribed.';
            }
        } catch (Throwable $e) {
            // Don't show visitors the raw exception (Mailchimp API errors can include account and list details).
            $data['message'] = 'Your submission could not be processed, please try again later.';
            /**
             * Fires when checking the subscription throws, e.g. to log the error.
             * @param Exception $e The exception.
             * @param WP_REST_Request $request The request.
             */
            do_action('email_download_subscription_error', $e, $request);
        }

        return rest_ensure_response($data);
    }

    /**
     * Can the user submit the form request?
     * Allows `Api::getMaxSubmissions()` submissions per client IP in any rolling hour. Successful submissions count
     * too, otherwise one subscribed address could be used to reset the limit while checking other addresses.
     * @param int $time
     * @return bool
     */
    private function canSubmitForm(int $time): bool
    {
        $key = $this->api->getTransientKey();
        $attempts = get_transient($key);
        $attempts = array_values(
            array_filter(
                is_array($attempts) ? $attempts : [],
                static fn(mixed $attempt): bool => is_int($attempt) && $attempt > $time - HOUR_IN_SECONDS
            )
        );

        if (count($attempts) >= $this->api->getMaxSubmissions()) {
            return false;
        }

        $attempts[] = $time;
        set_transient($key, $attempts, HOUR_IN_SECONDS);

        return true;
    }
}
