(function () {
  "use strict";

  function initReportsPage() {
    var select = document.querySelector(".select1");
    if (!select || typeof window.DualListbox !== "function") {
      return;
    }

    new window.DualListbox(select, {
      showAddButton: false,
      showAddAllButton: false,
      showRemoveButton: false,
      showRemoveAllButton: false,
      availableTitle: "שאר האפשריות",
      selectedTitle: 'כלול בדו"ח',
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initReportsPage);
    return;
  }

  initReportsPage();
})();
