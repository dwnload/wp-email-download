/* global jQuery, emailDownload */
(function ($) {
  'use strict'

  $(document).ready(function () {
    $('form.EmailDownload__form').on('submit', function (e) {
      e.preventDefault()
      const $this = $(this)
      const $button = $this.find('button')
      const $notice = $this.closest('.EmailDownload__wrapper').find('.EmailDownload__notice > p')
      const email = encodeURIComponent($this.find('input.EmailDownload__input').val())
      const showMessage = function (text) {
        $notice.parent().show()
        $notice.text(text)
        $button.attr('disabled', false)
      }

      $.ajax({
        method: 'POST',
        url: emailDownload.root + emailDownload.namespace + emailDownload.route + email,
        data: $(this).serialize(),
        beforeSend: function (xhr) {
          xhr.setRequestHeader('X-WP-Nonce', emailDownload.nonce)
          $button.attr('disabled', true)
        },
        success: function (response) {
          if (typeof response.success !== 'undefined' && response.success) {
            showMessage(emailDownload.success)
            $this.slideUp()
            document.location = response.url
            return
          }
          showMessage(response.message || emailDownload.failure)
        },
        error: function (xhr) {
          showMessage((xhr.responseJSON && xhr.responseJSON.message) || emailDownload.failure)
        }
      })
    })
  })
}(jQuery))
