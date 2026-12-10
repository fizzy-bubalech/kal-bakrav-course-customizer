// Formatters live outside the ready callback so the Node tests can load them.
var escapeHtml = (unsafe) => {
  return String(unsafe ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
};

// Convert a stored TIME value (total seconds) to HH:MM:SS.
var formatDuration = (value) => {
  if (value === null || value === undefined || value === "") {
    return escapeHtml(value);
  }

  const totalSeconds = Number(value);
  if (!Number.isFinite(totalSeconds) || totalSeconds < 0) {
    return escapeHtml(value);
  }

  const wholeSeconds = Math.floor(totalSeconds);
  const hours = Math.floor(wholeSeconds / 3600);
  const minutes = Math.floor((wholeSeconds % 3600) / 60);
  const seconds = wholeSeconds % 60;

  return `${String(hours).padStart(2, "0")}:${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;
};

// exercise_type is authoritative; is_time is legacy.
var formatResult = (result, exerciseType) => {
  if (String(exerciseType ?? "").toUpperCase() !== "TIME") {
    return escapeHtml(result);
  }

  return formatDuration(result);
};

// Pagination math lives outside the ready callback so the Node tests can load it.
var toInteger = (value) => {
  const parsed = parseInt(value, 10);
  return Number.isFinite(parsed) ? parsed : 0;
};

var calculateTotalPages = (totalCount, perPage) => {
  const count = Math.max(0, toInteger(totalCount));
  const size = Math.max(1, toInteger(perPage));
  return Math.max(1, Math.ceil(count / size));
};

var clampPage = (page, totalPages) => {
  const maxPage = Math.max(1, toInteger(totalPages));
  return Math.min(Math.max(1, toInteger(page)), maxPage);
};

var getPaginationState = (totalCount, currentPage, perPage) => {
  const count = Math.max(0, toInteger(totalCount));
  const totalPages = calculateTotalPages(count, perPage);
  const page = clampPage(currentPage, totalPages);

  return {
    totalItems: count,
    totalPages: totalPages,
    currentPage: page,
    isFirstPage: page === 1,
    isLastPage: page >= totalPages,
  };
};

jQuery(document).ready(function ($) {
  const resultsTable = $("#user-results-table");
  const applyFiltersButton = $("#apply-filters");
  let orderBy = "result_date";
  let order = "DESC";
  let currentPage = 1;
  let totalPages = 1;
  let totalItems = 0;
  const perPage = 10;

  const loadResults = (page = 1, announceSuccess = false) => {
    currentPage = clampPage(page, totalPages);
    const data = {
      action: "get_user_filtered_results",
      nonce: user_results_ajax.nonce,
      exercise_id: $("#filter-exercise").val(),
      search: $("#search-input").val(),
      order_by: orderBy,
      order: order,
      page: currentPage,
    };

    $.ajax({
      url: user_results_ajax.ajax_url,
      data: data,
      dataType: "json",
      success: (response) => {
        if (response.success && Array.isArray(response.data.results)) {
          updateTable(response.data.results);
          updateSortIndicators();
          updatePagination(response.data.total_count, currentPage);
          if (announceSuccess) {
            showSuccess("Filters applied.");
          }
        } else {
          console.error(
            "Error in AJAX response or invalid data format:",
            response,
          );
          showError(
            "Failed to load results. Please check the console for details.",
          );
        }
      },
      error: (xhr, status, error) => {
        console.error("AJAX request failed:", status, error);
        showError(
          "Failed to load results. Please check the console for details.",
        );
      },
    });
  };

  const updateTable = (results) => {
    const tbody = resultsTable.find("tbody");
    tbody.empty();

    if (results.length === 0) {
      tbody.append('<tr><td colspan="4">No results found</td></tr>');
      return;
    }

    const rows = results
      .map(
        (result) => `
                <tr>
                    <td>${escapeHtml(result.exercise_name)}</td>
                    <td>${formatResult(result.result, result.exercise_type)}</td>
                    <td>${result.result_date}</td>
                    <td>${result.is_metric == 1 ? "Yes" : "No"}</td>
                </tr>
            `,
      )
      .join("");

    tbody.html(rows);
  };

  const updateSortIndicators = () => {
    resultsTable.find("th").removeClass("sorted asc desc");
    const currentSortColumn = resultsTable.find(`th[data-sort="${orderBy}"]`);
    currentSortColumn.addClass("sorted " + order.toLowerCase());
    currentSortColumn.find(".sorting-indicator").css("display", "inline-block");
  };

  const updatePagination = (totalCount, requestedPage) => {
    const state = getPaginationState(totalCount, requestedPage, perPage);
    totalItems = state.totalItems;
    totalPages = state.totalPages;
    currentPage = state.currentPage;

    $(".displaying-num").text(`${totalItems} items`);
    $(".total-pages").text(totalPages);
    $("#current-page-selector").val(currentPage);

    $(".first-page, .prev-page").each(function () {
      $(this)
        .toggleClass("disabled", state.isFirstPage)
        .prop("disabled", state.isFirstPage);
    });
    $(".next-page, .last-page").each(function () {
      $(this)
        .toggleClass("disabled", state.isLastPage)
        .prop("disabled", state.isLastPage);
    });
  };

  const showMessage = (message, type) => {
    const container = $("#message-container");
    if (!container.length) {
      console.error("Missing #message-container; cannot show:", message);
      return;
    }

    container
      .html(`<div class="${type}">${escapeHtml(message)}</div>`)
      .show()
      .delay(3000)
      .fadeOut();
  };

  const showError = (message) => {
    showMessage(message, "error");
  };

  const showSuccess = (message) => {
    showMessage(message, "success");
  };

  // Event Listeners
  applyFiltersButton.on("click", (e) => {
    e.preventDefault();
    currentPage = 1;
    loadResults(currentPage, true);
  });

  $("#search-input").on("keydown", function (e) {
    if (e.keyCode === 13) {
      e.preventDefault();
      currentPage = 1;
      loadResults(currentPage, true);
    }
  });

  resultsTable.on("click", "th.sortable", function () {
    const newOrderBy = $(this).data("sort");
    if (newOrderBy === orderBy) {
      order = order === "ASC" ? "DESC" : "ASC";
    } else {
      orderBy = newOrderBy;
      order = "ASC";
    }
    currentPage = 1;
    loadResults(currentPage);
  });

  $(".first-page").on("click", function (e) {
    e.preventDefault();
    const targetPage = clampPage(1, totalPages);
    if (targetPage !== currentPage) {
      currentPage = targetPage;
      loadResults(currentPage);
    }
  });

  $(".prev-page").on("click", function (e) {
    e.preventDefault();
    const targetPage = clampPage(currentPage - 1, totalPages);
    if (targetPage !== currentPage) {
      currentPage = targetPage;
      loadResults(currentPage);
    }
  });

  $(".next-page").on("click", function (e) {
    e.preventDefault();
    const targetPage = clampPage(currentPage + 1, totalPages);
    if (targetPage !== currentPage) {
      currentPage = targetPage;
      loadResults(currentPage);
    }
  });

  $(".last-page").on("click", function (e) {
    e.preventDefault();
    const targetPage = clampPage(totalPages, totalPages);
    if (targetPage !== currentPage) {
      currentPage = targetPage;
      loadResults(currentPage);
    }
  });

  $("#current-page-selector").on("keydown", function (e) {
    if (e.keyCode === 13) {
      e.preventDefault();
      const newPage = clampPage($(this).val(), totalPages);
      if (newPage !== currentPage) {
        currentPage = newPage;
        loadResults(currentPage);
      }
    }
  });

  // Initial load
  loadResults(currentPage);
});
