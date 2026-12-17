// Nút "Xoá key": chỉ đánh dấu, key bị xoá khi lưu; bấm lần nữa để hoàn tác.
jQuery(document).on("click", ".spg-secret-clear", function () {
  const $button = jQuery(this);
  const $input = $button.prevAll("input").first();
  const $flag = $button.next('input[name="pg_clear_secrets[]"]');
  const pending = $flag.prop("disabled");
  const swap = $button.text();

  $flag.prop("disabled", !pending);
  $button.text($button.data("undo")).data("undo", swap);
  const placeholder = $input.attr("placeholder");
  $input.val("").prop("readonly", pending);
  $input.attr("placeholder", $button.data("pending"));
  $button.data("pending", placeholder);
});

jQuery(function ($) {
  function spg_init_select2($context) {
    if (
      typeof jQuery === "undefined" ||
      typeof jQuery.fn.select2 !== "function"
    ) {
      return;
    }
    $($context)
      .find("select")
      .filter(function () {
        return $(this).closest(".spg-meta-box, .spg-repeater").length > 0;
      })
      .not(".select2-hidden-accessible")
      .select2({
        width: "100%",
      });
  }
  spg_init_select2(document);

  function spg_condition_matches_field($control, field) {
    var name = $control.attr("name") || "";
    var id = $control.attr("id") || "";
    return (
      id === field ||
      name === field ||
      name === field + "[]" ||
      name.slice(-(field.length + 2)) === "[" + field + "]" ||
      name.slice(-(field.length + 4)) === "[" + field + "][]"
    );
  }

  function spg_get_condition_value($controls) {
    var $checkboxes = $controls.filter('input[type="checkbox"]');
    if ($checkboxes.length) {
      if ($checkboxes.length === 1) {
        return $checkboxes.first().is(":checked") ? "1" : "";
      }
      return $checkboxes
        .filter(":checked")
        .map(function () {
          return String($(this).val());
        })
        .get();
    }

    var $radios = $controls.filter('input[type="radio"]');
    if ($radios.length) {
      return String($radios.filter(":checked").val() || "");
    }

    var $control = $controls.first();
    if ($control.is("select[multiple]")) {
      return ($control.val() || []).map(String);
    }
    return String($control.val() || "");
  }

  function spg_evaluate_condition($controls, condition) {
    var value = spg_get_condition_value($controls);
    var expected =
      condition.value === true
        ? "1"
        : condition.value === false || condition.value == null
          ? ""
          : String(condition.value);
    var isEmpty = Array.isArray(value)
      ? value.length === 0
      : String(value).trim() === "";
    var matches;

    switch (condition.operator) {
      case "!=":
        matches = Array.isArray(value)
          ? value.indexOf(expected) === -1
          : String(value) !== expected;
        break;
      case "contains":
        matches = Array.isArray(value)
          ? value.indexOf(expected) !== -1
          : String(value).indexOf(expected) !== -1;
        break;
      case "not_contains":
        matches = Array.isArray(value)
          ? value.indexOf(expected) === -1
          : String(value).indexOf(expected) === -1;
        break;
      case "empty":
        matches = isEmpty;
        break;
      case "not_empty":
        matches = !isEmpty;
        break;
      case "checked":
        matches = !isEmpty;
        break;
      case "unchecked":
        matches = isEmpty;
        break;
      case "==":
      default:
        matches = Array.isArray(value)
          ? value.indexOf(expected) !== -1
          : String(value) === expected;
        break;
    }

    return condition.action === "hide" ? !matches : matches;
  }

  function spg_condition_matches($field, condition) {
    if (condition.any || condition.all) {
      var tests = (condition.any || condition.all).map(function (child) {
        return spg_condition_matches($field, child);
      });
      var matches = condition.any
        ? tests.indexOf(true) !== -1
        : tests.indexOf(false) === -1;
      return condition.action === "hide" ? !matches : matches;
    }

    if (!condition.field) {
      return false;
    }

    var $controls = $("input,select,textarea").filter(function () {
      return spg_condition_matches_field($(this), condition.field);
    });
    var $row = $field.closest("tr.spg-repeater-row");
    if ($row.length) {
      var $rowControls = $row.find("input,select,textarea").filter(function () {
        return spg_condition_matches_field($(this), condition.field);
      });
      if ($rowControls.length) {
        $controls = $rowControls;
      }
    }

    return $controls.length > 0 && spg_evaluate_condition($controls, condition);
  }

  function spg_update_conditional_fields() {
    $("[data-spg-condition]").each(function () {
      var $field = $(this);
      var condition;
      try {
        condition = JSON.parse($field.attr("data-spg-condition"));
      } catch (error) {
        return;
      }

      $field.toggle(condition && spg_condition_matches($field, condition));
    });

    // Cả khung cấu hình. Người dùng không thấy nút cho phép thì giữ trạng thái do máy chủ in ra.
    $("[data-spg-box-condition]").each(function () {
      var $marker = $(this);
      var condition = JSON.parse($marker.attr("data-spg-box-condition"));
      if (spg_condition_has_controls(condition)) {
        $marker
          .closest(".postbox")
          .toggleClass(
            "spg-box-hidden",
            !spg_condition_matches($marker, condition),
          );
      }
    });
  }

  function spg_condition_has_controls(condition) {
    return (condition.any || condition.all || [condition]).some(
      function (child) {
        return $("input,select,textarea").is(function () {
          return spg_condition_matches_field($(this), child.field);
        });
      },
    );
  }

  /** Ô nằm trong khung hoặc dòng đang bị ẩn theo điều kiện. */
  function spg_is_field_hidden($field) {
    return (
      $field.closest(".spg-box-hidden").length > 0 ||
      $field.parents("[data-spg-condition]").is(function () {
        return $(this).css("display") === "none";
      })
    );
  }

  $(document).on(
    "input change",
    "input,select,textarea",
    spg_update_conditional_fields,
  );
  spg_update_conditional_fields();

  $(".spg-repeater-rows").sortable({
    items: "> tr.spg-repeater-row",
    handle: ".spg-repeater-drag-handle",
    axis: "y",
    tolerance: "pointer",
    forcePlaceholderSize: true,
    cancel: "input,textarea,select,option,.spg-repeater-default-row",
    placeholder: "spg-repeater-sortable-placeholder",
    helper: function (event, $row) {
      var $originals = $row.children();
      var $helper = $row.clone();
      $helper.children().each(function (index) {
        $(this).width($originals.eq(index).width());
      });
      return $helper;
    },
    update: function () {
      var $rows = $(this);
      var $defaultRow = $rows.children(".spg-repeater-default-row").first();
      if ($defaultRow.length) {
        $defaultRow.prependTo($rows);
      }
      spg_update_repeater_row_numbers($rows);
    },
  });

  function spg_update_repeater_row_numbers($rows) {
    $rows.children(".spg-repeater-row").each(function (index) {
      $(this)
        .find(".spg-repeater-row-number")
        .text(index + 1);
    });
  }
  $(".spg-repeater-rows").each(function () {
    spg_update_repeater_row_numbers($(this));
  });

  var spgRepeaterIndex = Date.now();
  $(document).on("click", ".spg-repeater-add", function () {
    var $repeater = $(this).closest(".spg-repeater");
    var template = $repeater.children(".spg-repeater-template")[0];
    if (!template) {
      return;
    }

    var html = template.innerHTML.replace(/__INDEX__/g, spgRepeaterIndex++);
    var $row = $(html);
    var $rows = $repeater.find(".spg-repeater-rows").first();
    $rows.append($row);
    $rows.sortable("refresh");
    spg_update_repeater_row_numbers($rows);
    spg_init_select2($row);
    spg_update_conditional_fields();
  });

  $(document).on("click", ".spg-repeater-remove", function () {
    var $rows = $(this).closest(".spg-repeater-rows");
    $(this).closest(".spg-repeater-row").remove();
    spg_update_repeater_row_numbers($rows);
  });

  var $form = $("#post");

  if ($form.length) {
    function spg_is_field_empty($field) {
      var value = ($field.val() || "").toString().trim();
      if (!value) return true;
      return false;
    }

    $form.on("submit", function (e) {
      var $invalidFields = $();

      $(".spg-meta-box .spg-meta-box-required").each(function () {
        var $field = $(this);
        if (!spg_is_field_hidden($field) && spg_is_field_empty($field)) {
          $invalidFields = $invalidFields.add($field);
        }
      });

      if ($invalidFields.length) {
        e.preventDefault();

        $invalidFields.each(function () {
          var $field = $(this);
          $field.addClass("spg-field-invalid");

          var $container = $field.next(".select2-container");
          if ($container.length) {
            $container.addClass("spg-field-invalid");
          }
        });

        $invalidFields
          .first()
          .get(0)
          .scrollIntoView({ behavior: "smooth", block: "center" });
        $("#publishing-action .spinner.is-active").removeClass("is-active");
      }
    });

    $(document).on(
      "input change",
      ".spg-meta-box .spg-meta-box-required",
      function () {
        var $field = $(this);
        if (spg_is_field_empty($field)) return;

        $field.removeClass("spg-field-invalid");
        var $container = $field.next(".select2-container");
        if ($container.length) {
          $container.removeClass("spg-field-invalid");
        }
      },
    );
  }

  $("body").addClass("spg-ready");

  $(document).on("click", ".spg-meta-box-upload-btn", function (e) {
    e.preventDefault();
    if (typeof wp === "undefined" || !wp.media) {
      console.error("WordPress Media Library is not available on this screen.");
      return;
    }

    const button = $(this);
    const imageId = button.siblings(".spg-meta-box-upload-value");
    const wrapper = button.siblings(".spg-meta-box-upload-wrapper");

    const customUploader = wp
      .media({
        title: button.data("title"),
        library: {
          type: "image",
        },
        button: {
          text: "Use this image",
        },
        multiple: false,
      })
      .on("select", function () {
        const attachment = customUploader
          .state()
          .get("selection")
          .first()
          .toJSON();
        wrapper.find("img").remove();
        wrapper.addClass("show-image");
        wrapper.append('<img src="' + attachment.url + '">');
        button.next().show();
        imageId.val(attachment.id);
      });

    customUploader.on("open", function () {
      if (imageId.val()) {
        const selection = customUploader.state().get("selection");
        const attachment = wp.media.attachment(imageId.val());
        attachment.fetch();
        selection.add([attachment]);
      }
    });

    customUploader.open();
  });

  $(document).on("click", ".spg-meta-box-upload-remove", function (e) {
    e.preventDefault();
    const button = $(this);
    const wrapper = button.parents(".spg-meta-box-upload-wrapper");
    wrapper.removeClass("show-image");
    const imageId = wrapper.siblings(".spg-meta-box-upload-value");
    imageId.val("");
  });

  $(document).on("click", ".spg-meta-box-upload-edit", function (e) {
    e.preventDefault();
    const button = $(this);
    const wrapper = button.parents(".spg-meta-box-upload-wrapper");
    const main_button = wrapper.siblings(".spg-meta-box-upload-btn");
    main_button.trigger("click");
  });

  $(document).on("click", ".spg-meta-box-media-btn", function (e) {
    e.preventDefault();
    if (typeof wp === "undefined" || !wp.media) {
      console.error("WordPress Media Library is not available on this screen.");
      return;
    }

    const button = $(this);
    const mediaValue = button.siblings(".spg-meta-box-media-value");
    const preview = button.siblings(".spg-meta-box-media-preview");
    const mediaFrame = wp
      .media({
        title: button.data("title"),
        library: {
          type: button.data("library-type"),
        },
        button: {
          text: "Use this media",
        },
        multiple: false,
      })
      .on("select", function () {
        const attachment = mediaFrame
          .state()
          .get("selection")
          .first()
          .toJSON();
        const name = attachment.title || attachment.filename || attachment.url;
        const player = preview.find(".spg-meta-box-media-player");

        mediaValue.val(attachment.id);
        preview
          .find(".spg-meta-box-media-link")
          .attr("href", attachment.url)
          .text(name);
        if (player.length) {
          player.attr("src", attachment.url);
          player[0].load();
        }
        preview.show();
        button.text("Change media");
      });

    mediaFrame.on("open", function () {
      const currentId = mediaValue.val();
      if (currentId) {
        const selection = mediaFrame.state().get("selection");
        const attachment = wp.media.attachment(currentId);
        attachment.fetch();
        selection.add([attachment]);
      }
    });

    mediaFrame.open();
  });

  $(document).on("click", ".spg-meta-box-media-remove", function (e) {
    e.preventDefault();
    const preview = $(this).closest(".spg-meta-box-media-preview");
    preview.siblings(".spg-meta-box-media-value").val("");
    const player = preview.find(".spg-meta-box-media-player");
    if (player.length) {
      player.removeAttr("src");
      player[0].load();
    }
    preview.siblings(".spg-meta-box-media-btn").text("Select media");
    preview.hide();
  });

  if (
    typeof wp !== "undefined" &&
    wp.media &&
    wp.media.view &&
    wp.media.view.Attachment
  ) {
    wp.media.view.Attachment.prototype.toggleSelectionHandler = function (
      event,
    ) {
      if ("INPUT" === event.target.nodeName) {
        return;
      }
      if ([37, 38, 39, 40].indexOf(event.keyCode) !== -1) {
        this.arrowEvent(event);
        return;
      }
      if ("keydown" === event.type && 13 !== event.keyCode) {
        return;
      }

      const method = event.shiftKey ? "between" : "toggle";

      this.toggleSelection({ method: method });
      this.controller.trigger("selection:toggle");
    };
  }

  $(".spg-meta-box-gallery-wrapper").sortable({
    items: "> .spg-meta-box-gallery-item",
    tolerance: "pointer",
    placeholder: "spg-gallery-sortable-placeholder",
    forcePlaceholderSize: true,
    update: function () {
      const wrapper = $(this);
      const galleryValue = wrapper.siblings(".spg-meta-box-gallery-value");
      const ids = wrapper
        .find("> .spg-meta-box-gallery-item")
        .map(function () {
          return String($(this).data("id"));
        })
        .get();
      galleryValue.val(ids.join(","));
    },
  });

  $(document).on("click", ".spg-meta-box-gallery-btn", function (e) {
    e.preventDefault();
    if (typeof wp === "undefined" || !wp.media) {
      console.error("WordPress Media Library is not available on this screen.");
      return;
    }

    const button = $(this);
    const galleryValue = button.siblings(".spg-meta-box-gallery-value");
    const wrapper = button.siblings(".spg-meta-box-gallery-wrapper");

    const customUploader = wp
      .media({
        title: button.data("title"),
        library: {
          type: "image",
        },
        button: {
          text: "Use these images",
        },
        multiple: true,
      })
      .on("select", function () {
        const attachments = customUploader.state().get("selection").toJSON();
        const currentIds = galleryValue.val()
          ? galleryValue.val().split(",").filter(Boolean)
          : [];

        attachments.forEach(function (attachment) {
          const idStr = String(attachment.id);
          if (currentIds.indexOf(idStr) !== -1) {
            return; // đã có sẵn, không thêm trùng
          }
          currentIds.push(idStr);
          const thumbUrl =
            attachment.sizes && attachment.sizes.thumbnail
              ? attachment.sizes.thumbnail.url
              : attachment.url;
          wrapper.append(
            '<li class="spg-meta-box-gallery-item" data-id="' +
              attachment.id +
              '"><img src="' +
              thumbUrl +
              '"><a class="spg-meta-box-gallery-remove" href="#"><i class="dashicons dashicons-no-alt"></i></a></li>',
          );
        });

        wrapper.addClass("show-image");
        galleryValue.val(currentIds.join(","));
        wrapper.sortable("refresh");
      });

    customUploader.on("open", function () {
      const currentIds = galleryValue.val()
        ? galleryValue.val().split(",").filter(Boolean)
        : [];
      if (currentIds.length) {
        const selection = customUploader.state().get("selection");
        currentIds.forEach(function (id) {
          const attachment = wp.media.attachment(id);
          attachment.fetch();
          selection.add(attachment);
        });
      }
    });

    customUploader.open();
  });

  $(document).on("click", ".spg-meta-box-gallery-remove", function (e) {
    e.preventDefault();
    const button = $(this);
    const item = button.parents(".spg-meta-box-gallery-item");
    const wrapper = item.parents(".spg-meta-box-gallery-wrapper");
    const galleryValue = wrapper.siblings(".spg-meta-box-gallery-value");
    const removeId = String(item.data("id"));

    const currentIds = galleryValue.val()
      ? galleryValue.val().split(",").filter(Boolean)
      : [];
    const newIds = currentIds.filter(function (id) {
      return id !== removeId;
    });

    galleryValue.val(newIds.join(","));
    item.remove();
    wrapper.sortable("refresh");
    if (!newIds.length) {
      wrapper.removeClass("show-image");
    }
  });

  $(document).on("click", ".quick-view-product-item-header", function (e) {
    e.preventDefault();
    var $btn = $(this);
    $btn.toggleClass("active");
    $btn.siblings(".quick-view-product-item-body").slideToggle();
  });

  function spg_add_notice(message, type = "error", onClose = null) {
    spg_popper_notice(message, type, onClose);
  }

  function spg_popper_notice(message, type = "success", onClose = null) {
    let main_class_popper = "spg-notice-modal";
    let iconStyle = "";
    let iconClass = "";
    if (type == "success") {
      main_class_popper += " notice-success";
      iconStyle = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
    } else if (type == "warning") {
      main_class_popper += " notice-warning";
      iconStyle = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
    } else {
      type = "error";
      main_class_popper += " notice-error";
      iconStyle = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M18 6 6 18M6 6l12 12" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
    }

    const noticeId =
      "spg-notice-" + Date.now() + "-" + Math.floor(Math.random() * 1000);
    const html = `
          <div id="${noticeId}" class="spg-notice spg-notice-${type}">
              <span class="spg-notice-icon">${iconStyle}</span>
              <span class="spg-notice-message">${message}</span>
              <button type="button" class="spg-notice-close" aria-label="Đóng"></button>
          </div>
      `;

    spg_add_notice_popper(html, main_class_popper, onClose);
  }

  function spg_add_notice_popper(content, extraClass = "", onClose = null) {
    const mainId = "spg-notice-modal";
    const $_modal = document.getElementById(mainId);
    if ($_modal) {
      $_modal.remove();
    }

    document.body.insertAdjacentHTML(
      "beforeend",
      `
      <div id="${mainId}" class="spg-modal ${extraClass}">
        <div class="spg-modal-overlay"></div>
        <div class="spg-modal-container">
          <div class="spg-modal-content">
            <div class="spg-modal-main">
              ${content}
              <button type="button" class="spg-modal-close" title="Đóng"></button>
            </div>
          </div>
        </div>
      </div>
    `,
    );

    const $modal = jQuery("#" + mainId);

    const closeModal = function () {
      $modal.remove();

      if (typeof onClose === "function") {
        onClose();
      }
    };

    setTimeout(function () {
      $modal.addClass("show");
    }, 100);

    // Click nút close
    $modal.on("click", ".spg-modal-close, .cfp-main-close", function () {
      closeModal();
    });
  }

  function spg_add_popper(content, extraClass = "", onClose = null) {
    const mainId = "spg-modal";
    const $_modal = document.getElementById(mainId);
    if ($_modal) {
      $_modal.remove();
    }

    document.body.insertAdjacentHTML(
      "beforeend",
      `
      <div id="${mainId}" class="spg-modal ${extraClass}">
        <div class="spg-modal-overlay"></div>
        <div class="spg-modal-container">
          <div class="spg-modal-content">
            <div class="spg-modal-main">
              ${content}
              <button type="button" class="spg-modal-close" title="Đóng"></button>
            </div>
          </div>
        </div>
      </div>
    `,
    );

    const $modal = jQuery("#" + mainId);

    const closeModal = function () {
      $modal.remove();

      if (typeof onClose === "function") {
        onClose();
      }
    };

    setTimeout(function () {
      $modal.addClass("show");
    }, 100);

    // Click nút close
    $modal.on("click", ".spg-modal-close, .cfp-main-close", function () {
      closeModal();
    });
  }

  function spg_add_confirm(content, onYes = null, onNo = null, options = {}) {
    if (typeof onYes === "function" || typeof onNo === "function") {
      spg_popper_confirm(content, onYes, onNo, options);
      return;
    }

    return new Promise(function (resolve) {
      spg_popper_confirm(
        content,
        function (closeConfirm) {
          closeConfirm();
          resolve(true);
        },
        function () {
          resolve(false);
        },
        options,
      );
    });
  }

  window.spg_add_notice = spg_add_notice;
  window.spg_add_confirm = spg_add_confirm;

  function spg_popper_confirm(
    content,
    onYes = null,
    onNo = null,
    options = {},
  ) {
    const {
      yesText = "Đồng ý",
      noText = "Huỷ",
      title = "",
      icon = "success",
    } = options;

    const noticeId =
      "spg-confirm-" + Date.now() + "-" + Math.floor(Math.random() * 1000);

    let main_class_popper = "spg-confirm-modal";
    let iconStyle = "";
    let iconClass = "";
    if (icon == "success") {
      main_class_popper += " confirm-success";
      iconStyle = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
    } else if (icon == "warning") {
      main_class_popper += " confirm-warning";
      iconStyle = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
    } else if (icon.length) {
      main_class_popper += " confirm-error";
      iconStyle = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M18 6 6 18M6 6l12 12" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
    }

    const html = `
      <div id="${noticeId}" class="spg-notice spg-confirm">
          ${iconStyle ? `<div class="spg-confirm-icon">${iconStyle}</div>` : ""}
          ${title ? `<div class="spg-confirm-title">${title}</div>` : ""}
          <div class="spg-notice-message">${content}</div>
          <div class="spg-confirm-actions">
              <button type="button" class="spg-confirm-btn spg-confirm-no">${noText}</button>
              <button type="button" class="spg-confirm-btn spg-confirm-yes">
                  <span class="spg-confirm-yes-text">${yesText}</span>
                  <span class="spg-spinner spg-confirm-yes-spinner" style="display:none;"></span>
              </button>
          </div>
      </div>
  `;

    spg_add_confirm_popper(html, main_class_popper, onYes, onNo);
  }

  function spg_add_confirm_popper(
    content,
    extraClass = "",
    onYes = null,
    onNo = null,
  ) {
    const mainId = "spg-confirm-modal";
    const $_modal = document.getElementById(mainId);
    if ($_modal) {
      $_modal.remove();
    }

    document.body.insertAdjacentHTML(
      "beforeend",
      `
      <div id="${mainId}" class="spg-modal ${extraClass}">
        <div class="spg-modal-overlay"></div>
        <div class="spg-modal-container">
          <div class="spg-modal-content">
            <div class="spg-modal-main">
              ${content}
            </div>
          </div>
        </div>
      </div>
    `,
    );

    const $modal = jQuery("#" + mainId);
    const $yesBtn = $modal.find(".spg-confirm-yes");
    const $noBtn = $modal.find(".spg-confirm-no");
    let closed = false;

    const closeModal = function () {
      if (closed) return;
      closed = true;
      $modal.remove();
    };

    const setYesLoading = function (isLoading) {
      $yesBtn.prop("disabled", isLoading);
      $noBtn.prop("disabled", isLoading);
      $yesBtn.find(".spg-confirm-yes-text").toggle(!isLoading);
      $yesBtn.find(".spg-confirm-yes-spinner").toggle(isLoading);
    };

    setTimeout(function () {
      $modal.addClass("show");
    }, 100);

    $noBtn.on("click", function () {
      closeModal();
      if (typeof onNo === "function") {
        onNo();
      }
    });

    $yesBtn.on("click", function () {
      if (typeof onYes !== "function") {
        closeModal();
        return;
      }

      setYesLoading(true);
      onYes(closeModal, setYesLoading);
    });
  }
});
