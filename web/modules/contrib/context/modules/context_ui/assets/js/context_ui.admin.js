(($, Drupal) => {
  /**
   * This is a generic table filter that works with any table formatted in the
   * correct way with classes and data attributes.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Attaches the behavior for the block filtering.
   */
  Drupal.behaviors.contextTableFilter = {
    attach(context) {
      const $input = $(
        once('context-table-filter', 'input.context-table-filter', context),
      );
      const $table = $($input.attr('data-element'));
      let $filterRows;

      /**
       * Filters the table rows.
       *
       * @param {jQuery.Event} e
       *   The jQuery event for the keyup event that triggered the filter.
       */
      function filterTableRows(e) {
        const query = e.target.value.toLowerCase();

        /**
         * Shows or hides the Table rows based on the query.
         *
         * @param {number} index
         *   The index in the loop, as provided by `jQuery.each`
         *
         * @param {HTMLElement} label
         *   The label of the block.
         */
        function toggleTableRow(index, label) {
          const $label = $(label);
          const $row = $label.parent().parent();
          const textMatch =
            ($label[0].textContent ?? '').toLowerCase().indexOf(query) !== -1;

          $row.toggle(textMatch);
        }

        // Filter if the length of the query is at least 2 characters.
        if (query.length >= 2) {
          $filterRows.each(toggleTableRow);
        } else {
          $filterRows.each(function () {
            $(this).parent().parent().show();
          });
        }
      }

      // Only attach the filter listener if there is a table to filter.
      if ($table.length) {
        $filterRows = $table.find('.context-table-filter-text-source');
        $input.on('keyup', filterTableRows);
      }
    },
  };
})(jQuery, Drupal, once);
