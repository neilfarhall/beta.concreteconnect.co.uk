(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.ccAsyncPoll = {
    attach: function (context) {
      once('cc-async-poll', '[data-cc-poll-url]', context).forEach(function (element) {
        const url = new URL(element.getAttribute('data-cc-poll-url'), window.location.href);
        url.searchParams.set('destination', window.location.pathname + window.location.search);
        Drupal.ajax({
          url: url.pathname + url.search,
          element: element,
          httpMethod: 'GET',
          progress: false
        }).execute();
      });
    }
  };
})(Drupal, once);
