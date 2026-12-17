jQuery(document).ready(function ($) {
  // Gắn nonce vào mọi request AJAX của plugin.
  $.ajaxPrefilter(function (options) {
    if (
      typeof options.data === "string" &&
      /(^|&)action=pg_/.test(options.data)
    ) {
      options.data += "&pg_nonce=" + encodeURIComponent(pg.ajaxNonce);
    }
  });
  $(document).on("click", ".output-copy", function () {
    const html = $(this)
      .closest(".pg-field")
      .find(".output-value")
      .html()
      .trim();

    navigator.clipboard.writeText(html).then(() => {
      const $btn = $(this);
      const original = $btn.text();
      $btn.text("Đã sao chép!");
      setTimeout(() => $btn.text(original), 2000);
    });
  });
  $(document).on("click", ".pg-create-doc a", async function (e) {
    e.preventDefault();

    $this = $(this);

    console.log($this.data("post-id"));

    if (
      await spg_add_confirm(
        "Bạn có chắc chắn muốn tạo file Google Document không?",
      )
    ) {
      if (!$this.hasClass("processing")) {
        const btn_text = $this.text();
        $this.text("⏳ Đang tạo file...");
        $.ajax({
          url: pg.ajaxurl,
          type: "post",
          data: {
            action: "pg_google_document_create",
            post_id: $this.data("post-id"),
          },
          beforeSend: function () {
            $this.addClass("processing");
          },
          success: function (response) {
            $this.removeClass("processing");
            let data = response.data;
            if (response.success) {
              if (data.message) {
                spg_add_notice(data.message, "success", function () {
                  window.location.reload();
                });
              } else {
                window.location.reload();
              }
            } else {
              $this.text(btn_text);
              if (data.message) {
                spg_add_notice(data.message);
              } else {
                spg_add_notice("Đã có lỗi xảy ra");
              }
            }
          },
          error: function (jqXHR, textStatus, errorThrown) {
            $this.text(btn_text);
            $this.removeClass("processing");
            console.log(
              "The following error occured: " + textStatus,
              errorThrown,
            );
          },
        });
      }
    }
  });

  $(document).on("click", ".pg-view-output a", function (e) {
    e.preventDefault();
    const $this = $(this);
    pg.flag_ajax = true;
    if (!$this.hasClass("processing")) {
      xhr = $.ajax({
        url: pg.ajaxurl,
        type: "POST",
        data: {
          action: "pg_view_output",
          post_id: $this.data("post-id"),
        },
        dataType: "json",
        beforeSend: function () {
          $this.addClass("processing");
        },
        success: function (response) {
          $this.removeClass("processing");
          if (response.success) {
            const data = response.data;
            const html = data.html;
            pg.post_id = data.post_id;
            add_pg_popper(html);

            const object_wrapper = $(".pg-tab-item.pg-view-output");
            const object_content = object_wrapper.find(".pg-tab-item-content");
            pg_init_editor("pg-article-content", "content");
          } else {
            spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
          }
        },
        error: function (jqXHR, textStatus, errorThrown) {
          $this.removeClass("processing");
          spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
        },
      });
    }
  });

  function check_reload_notice() {
    if ($(".pg-article-status").length > 0) {
      xhr = $.ajax({
        url: pg.ajaxurl,
        type: "POST",
        data: {
          action: "pg_reload_notice",
          post_id: $("#post_ID").val(),
        },
        dataType: "json",
        success: function (response) {
          data = response.data;
          if (response.success) {
            if (data.html) {
              $(".pg-article-status").replaceWith(data.html);
              setTimeout(function () {
                check_reload_notice();
              }, 10000);
            } else {
              spg_add_notice("Đã tạo bài thành công!", "success", function () {
                window.location.reload();
              });
            }
          }
        },
        error: function (jqXHR, textStatus, errorThrown) {
          $this.removeClass("processing");
          spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
        },
      });
    }
  }
  check_reload_notice();

  $(document).on("click", ".pg-push-cms-auto a", async function (e) {
    e.preventDefault();
    const $this = $(this);
    pg.flag_ajax = true;
    if (!$this.hasClass("processing")) {
      if (
        await spg_add_confirm(
          "Bạn có chắc chắn tạo audio, gallery và push sang CMS không?",
        )
      ) {
        xhr = $.ajax({
          url: pg.ajaxurl,
          type: "POST",
          data: {
            action: "pg_push_cms_auto",
            nonce: pg.pushCmsNonce,
            post_id: $this.data("post-id"),
          },
          dataType: "json",
          beforeSend: function () {
            $this.addClass("processing");
          },
          success: function (response) {
            $this.removeClass("processing");
            data = response.data;
            if (response.success) {
              spg_add_notice(data.message, "success", function () {
                window.location.reload();
              });
            } else {
              if (data.message) {
                spg_add_notice(data.message);
              } else {
                spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
              }
            }
          },
          error: function (jqXHR, textStatus, errorThrown) {
            $this.removeClass("processing");
            spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
          },
        });
      }
    }
  });

  $(document).on("click", ".pg-generate-summary-audio a", async function (e) {
    e.preventDefault();
    const $this = $(this);
    pg.flag_ajax = true;
    if (!$this.hasClass("processing")) {
      if (await spg_add_confirm("Bạn có chắc chắn tạo audio không?")) {
        xhr = $.ajax({
          url: pg.ajaxurl,
          type: "POST",
          data: {
            action: "pg_generate_init_create_audio",
            post_id: $this.data("post-id"),
          },
          dataType: "json",
          beforeSend: function () {
            $this.addClass("processing");
          },
          success: function (response) {
            $this.removeClass("processing");
            const data = response.data;
            if (response.success) {
              const html = data.html;
              pg.post_id = data.post_id;
              add_pg_popper(html);

              const object_wrapper = $(".pg-tab-item.pg-create-audio");
              const object_content = object_wrapper.find(
                ".pg-tab-item-content",
              );
              pg_init_editor("pg-article-content", "content");
              pg_init_processbar(object_content);
              pg_generate_handle_create_audio(object_content);
            } else {
              if (data.message) {
                spg_add_notice(data.message);
              } else {
                spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
              }
            }
          },
          error: function (jqXHR, textStatus, errorThrown) {
            $this.removeClass("processing");
            spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
          },
        });
      }
    }
  });

  function pg_generate_handle_create_audio(object_content) {
    xhr = $.ajax({
      url: pg.ajaxurl,
      type: "POST",
      data: {
        action: "pg_generate_handle_create_audio",
        post_id: pg.post_id,
      },
      dataType: "json",
      success: async function (response) {
        const data = response.data;
        if (response.success) {
          if (pg.flag_ajax) {
            if (data.done === false) {
              pg_set_processbar(object_content, data.percent);
              setTimeout(function () {
                pg_generate_handle_create_audio(object_content);
              }, 10000);
            } else {
              const content = data.content;
              if (content !== null) {
                pg_update_editor("pg-article-content", content);
                jQuery("#pg-generate-audio").prop("disabled", false);
                pg_handle_error(object_content);
              }
            }
          } else {
            pg_handle_error(object_content);
          }
        } else {
          if (data.message) {
            message = data.message;
          } else {
            message = "Đã có lỗi xảy ra";
          }
          pg_handle_error(object_content, message);
        }
      },
      error: function (jqXHR, textStatus, errorThrown) {
        message = "The following error occured: " + textStatus;
        pg_handle_error(object_content, message);
      },
    });
  }

  $(document).on("click", "#pg-generate-audio", function (e) {
    e.preventDefault();
    const $this = $(this);
    pg.flag_ajax = true;
    jQuery("#pg-generate-audio").prop("disabled", true);
    if (!$this.hasClass("processing")) {
      tinyMCE.triggerSave();
      const object_content = $(".pg-tab-item.pg-create-audio");
      const content = object_content.find("#pg-article-content").val().trim();
      xhr = $.ajax({
        url: pg.ajaxurl,
        type: "POST",
        data: {
          action: "pg_generate_handle_generate_init_audio",
          post_id: pg.post_id,
          content: content,
        },
        dataType: "json",
        beforeSend: function () {
          pg_set_processbar(object_content, 5);
        },
        success: async function (response) {
          const data = response.data;
          if (response.success) {
            if (pg.flag_ajax) {
              pg_init_processbar(object_content);
              pg_generate_handle_generate_audio(object_content, data.percent);
            } else {
              pg_handle_error(object_content);
            }
          } else {
            if (data.message) {
              message = data.message;
            } else {
              message = "Đã có lỗi xảy ra";
            }
            pg_handle_error(object_content, message);
          }
        },
        error: function (jqXHR, textStatus, errorThrown) {
          message = "The following error occured: " + textStatus;
          pg_handle_error(object_content, message);
        },
      });
    }
  });

  function pg_generate_handle_generate_audio(object_content, percent) {
    xhr = $.ajax({
      url: pg.ajaxurl,
      type: "POST",
      data: {
        action: "pg_generate_handle_generate_handle_audio",
        post_id: pg.post_id,
        percent: percent,
      },
      dataType: "json",
      success: async function (response) {
        const data = response.data;
        if (response.success) {
          if (pg.flag_ajax) {
            if (data.done === false) {
              pg_set_processbar(object_content, data.percent);
              setTimeout(function () {
                pg_generate_handle_generate_audio(object_content, data.percent);
              }, 10000);
            } else {
              spg_add_notice(data.message);
              if (data.redirect_url) {
                window.location.href = data.redirect_url;
              }
              pg_handle_error(object_content);
            }
          } else {
            pg_handle_error(object_content);
          }
        } else {
          if (data.message) {
            message = data.message;
          } else {
            message = "Đã có lỗi xảy ra";
          }
          pg_handle_error(object_content, message);
        }
      },
      error: function (jqXHR, textStatus, errorThrown) {
        message = "The following error occured: " + textStatus;
        pg_handle_error(object_content, message);
      },
    });
  }

  function add_pg_popper($content, $class = "") {
    if ($class === undefined) {
      $class = "";
    } else {
      $class = " " + $class;
    }
    $html = '<div id="pg-popper" class="pg-popper' + $class + '">';
    $html += '<div class="pg-popper-overlay"></div>';
    $html += '<div class="pg-popper-container"><div class="pg-popper-content">';
    $html += '<div class="pg-popper-main">';
    $html += $content;
    $html +=
      '<button title="Close (Esc)" type="button" class="pg-popper-close"/>';
    $html += "</div>";
    $html += "</div>";
    $html += "</div>";
    $html += "</div>";
    jQuery("body").append($html);
  }

  $(document).on("click", ".pg-popper-close", function (e) {
    e.preventDefault();
    pg.flag_ajax = false;
    $(".pg-popper").remove();
  });

  function pg_init_editor(editorId, cloneFrom = "content") {
    // Xóa nếu đã có
    if (typeof tinymce !== "undefined" && tinymce.get(editorId)) {
      tinymce.execCommand("mceRemoveEditor", false, editorId);
    }
    if (typeof QTags !== "undefined" && QTags.instances[editorId]) {
      delete QTags.instances[editorId];
    }

    // Clone config từ editor gốc (ví dụ 'content' hoặc meta box khác)
    let mceSettings = JSON.parse(
      JSON.stringify(tinyMCEPreInit.mceInit[cloneFrom]),
    );
    let qtSettings = JSON.parse(
      JSON.stringify(tinyMCEPreInit.qtInit[cloneFrom]),
    );

    // Update id cho textarea mới
    mceSettings.selector = `#${editorId}`;
    mceSettings.id = editorId;
    qtSettings.id = editorId;

    let lineHeight = 20; // px, ước lượng chiều cao 1 dòng
    mceSettings.wp_autoresize_on = false; // tắt auto-resize mặc định
    mceSettings.height = 20 * lineHeight;

    // Đăng ký vào tinyMCEPreInit để wp.editor hiểu
    tinyMCEPreInit.mceInit[editorId] = mceSettings;
    tinyMCEPreInit.qtInit[editorId] = qtSettings;

    // Khởi tạo editor
    wp.editor.initialize(editorId, {
      tinymce: mceSettings,
      quicktags: qtSettings,
      mediaButtons: true,
    });
  }

  function pg_update_editor(editorId, newContent) {
    // Nếu TinyMCE đã init cho editor này
    if (typeof tinymce !== "undefined" && tinymce.get(editorId)) {
      tinymce.get(editorId).setContent(newContent);
      tinymce.get(editorId).focus();
    }

    // Cập nhật cho textarea (để sync dữ liệu khi submit)
    let textarea = document.getElementById(editorId);
    if (textarea) {
      textarea.value = newContent;
    }

    // Sync dữ liệu TinyMCE -> textarea
    if (typeof tinyMCE !== "undefined") {
      tinyMCE.triggerSave();
    }
  }

  function pg_template_processbar() {
    const percent = 5;
    $html =
      '<div class="pg-progress-wrapper"><div class="pg-progress-inner"><div class="pg-progress-striped" style="--value:' +
      percent +
      '%"><div class="pg-progress-bar"></div><div class="pg-progress-percent">' +
      percent +
      "%</div></div></div></div>";
    return $html;
  }

  function pg_init_processbar(object) {
    const bar_html = pg_template_processbar();
    object.prepend(bar_html);
    object.addClass("pg-progressing");
  }

  function pg_remove_processbar(object) {
    object.removeClass("pg-progressing");
    object.find(".pg-progress-wrapper").remove();
  }

  function pg_random(min, max) {
    return Math.floor(Math.random() * (max - min + 1)) + min;
  }

  function pg_get_percent(part, total, decimals = 0) {
    let percent_init = parseInt(pg.percent_init);
    let percent = (part / total) * (100 - percent_init) + percent_init;
    if (percent < 100) {
      percent_init =
        ((part - 1) / total) * (100 - pg.percent_init) + percent_init;
      percent_init = Math.floor(percent + percent_init) / 2;
      percent = pg_random(percent_init, percent);
    }
    return percent.toFixed(decimals);
  }

  function pg_set_processbar(object, percent) {
    const progress = object.find(".pg-progress-wrapper");
    if (progress.length > 0) {
      progress.find(".pg-progress-striped").css("--value", percent + "%");
      progress.find(".pg-progress-percent").text(percent + "%");
    }
  }

  function pg_handle_error(object, message = "") {
    pg.flag_ajax = false;
    pg_remove_processbar(object);
    if (message) {
      spg_add_notice(message);
    }
  }

  $(document).on("click", ".pg-push-cms a, #pg-push-cms", async function (e) {
    e.preventDefault();
    const $this = $(this);
    const postId = $this.data("post-id");

    if (!$this.hasClass("processing")) {
      spg_add_confirm(
        "Đăng bài này? Nếu bài đã được đăng trước đó, nội dung hiện có sẽ bị ghi đè.",
        function (closeConfirm, setYesLoading) {
          $.ajax({
            url: pg.ajaxurl,
            type: "POST",
            data: {
              action: "pg_push_partner_cms",
              nonce: pg.pushCmsNonce,
              post_id: postId,
            },
            dataType: "json",
            beforeSend: function () {
              $this.addClass("processing");
            },
            success: function (response) {
              closeConfirm();
              setYesLoading(false);
              $this.removeClass("processing");
              const data = response.data;
              if (response.success) {
                if (data.message) {
                  spg_add_notice(data.message, "success", function () {
                    location.reload();
                  });
                }
              } else {
                spg_add_notice(data.message || "Đã có lỗi xảy ra");
              }
            },
            error: function (jqXHR, textStatus, errorThrown) {
              closeConfirm();
              setYesLoading(false);
              $this.removeClass("processing");
              spg_add_notice("Đã có lỗi xảy ra");
            },
          });
        },
      );
    }
  });

  $("#pg-recheck-btn").on("click", async function () {
    const btn = $(this);
    const postId = btn.data("post-id");
    const status = $("#pg-recheck-status");
    if (await spg_add_confirm("Bạn có chắc muốn re-check không?")) {
      btn.prop("disabled", true).text("⏳ Đang kiểm tra...");
      status.text("");

      $.ajax({
        url: pg.ajaxurl,
        method: "POST",
        data: {
          action: "pg_recheck",
          post_id: postId,
        },
        beforeSend: function () {
          btn.prop("disabled", true).text("⏳ Đang kiểm tra...");
        },
      })
        .done(function (res) {
          if (res.success) {
            status.css("color", "#16a34a").text("✓ Xong — đang tải lại...");
            setTimeout(() => location.reload(), 800);
          } else {
            status
              .css("color", "#dc2626")
              .text("✗ " + (res.data?.message || "Lỗi không xác định"));
            btn.prop("disabled", false).text("🔄 Re-check tiêu chí chưa đạt"); // fallback
          }
        })
        .fail(function () {
          status.css("color", "#dc2626").text("✗ Lỗi kết nối");
          btn.prop("disabled", false).text("🔄 Re-check tiêu chí chưa đạt"); // fallback
        });
    }
  });

  $(document).on("click", ".pg-generate-thumbnail a", async function (e) {
    e.preventDefault();
    const $this = $(this);
    pg.flag_ajax = true;
    pg.post_id = $this.data("post-id");
    if (!$this.hasClass("processing")) {
      if (await spg_add_confirm("Bạn có chắc tạo ảnh đại diện không?")) {
        xhr = $.ajax({
          url: pg.ajaxurl,
          type: "POST",
          data: {
            action: "pg_generate_thumbnail",
            post_id: pg.post_id,
          },
          dataType: "json",
          beforeSend: function () {
            $this.addClass("processing");
          },
          success: function (response) {
            const data = response.data;
            $this.removeClass("processing");
            if (response.success) {
              const html = data.html;
              pg.post_id = data.post_id;
              add_pg_popper(html);

              const object_wrapper = $(".pg-tab-item.pg-generate-thumbnail");
              const object_content = object_wrapper.find(
                ".pg-tab-item-content",
              );
              pg_init_processbar(object_content);
              pg_generate_thumbnail(object_content);
            } else {
              if (data.message) {
                spg_add_notice(data.message);
              } else {
                spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
              }
            }
          },
          error: function (jqXHR, textStatus, errorThrown) {
            $this.removeClass("processing");
            spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
          },
        });
      }
    }
  });

  function pg_generate_thumbnail(object_content) {
    xhr = $.ajax({
      url: pg.ajaxurl,
      type: "POST",
      data: {
        action: "pg_generate_handle_insert_thumbnail",
        post_id: pg.post_id,
      },
      dataType: "json",
      success: async function (response) {
        const data = response.data;
        if (response.success) {
          if (pg.flag_ajax) {
            if (data.done === false) {
              pg_set_processbar(object_content, data.percent);
              setTimeout(function () {
                pg_generate_thumbnail(object_content);
              }, 10000);
            } else {
              const image = data.image;
              if (image) {
                $("#pg-field-thumbnail").html(image);
                jQuery("#pg-generate-upload-content-thumbnail").prop(
                  "disabled",
                  false,
                );
                pg_handle_error(object_content);
              } else if (content !== null) {
                pg_update_editor("pg-article-content", content);
                jQuery("#pg-generate-upload-content-thumbnail").prop(
                  "disabled",
                  false,
                );
                pg_handle_error(object_content);
              }
            }
          } else {
            pg_handle_error(object_content);
          }
        } else {
          if (data.message) {
            message = data.message;
          } else {
            message = "Đã có lỗi xảy ra";
          }
          pg_handle_error(object_content, message);
        }
      },
      error: function (jqXHR, textStatus, errorThrown) {
        message = "The following error occured: " + textStatus;
        pg_handle_error(object_content, message);
      },
    });
  }

  $(document).on(
    "click",
    "#pg-generate-upload-content-thumbnail",
    function (e) {
      e.preventDefault();
      const $this = $(this);
      pg.flag_ajax = true;
      let post_data = {
        action: "pg_generate_handle_upload_thumbnail",
        post_id: $this.data("post-id"),
      };
      jQuery("#pg-generate-upload-content-thumbnail").prop("disabled", true);
      const object_content = $(".pg-tab-item.pg-generate-thumbnail");
      check_progress = true;
      if (!$this.hasClass("processing") && check_progress) {
        xhr = $.ajax({
          url: pg.ajaxurl,
          type: "POST",
          data: post_data,
          dataType: "json",
          beforeSend: function () {
            pg_init_processbar(object_content);
          },
          success: function (response) {
            $this.removeClass("processing");
            if (response.success) {
              data = response.data;
              spg_add_notice(data.message);
              if (data.redirect) {
                window.location.href = data.redirect;
              }
            } else {
              spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
              jQuery("#pg-generate-upload-content-thumbnail").prop(
                "disabled",
                false,
              );
            }
          },
          error: function (jqXHR, textStatus, errorThrown) {
            $this.removeClass("processing");
            spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
            jQuery("#pg-generate-upload-content-thumbnail").prop(
              "disabled",
              false,
            );
          },
        });
      } else {
        jQuery("#pg-generate-upload-content-thumbnail").prop("disabled", false);
      }
    },
  );

  $(document).on("click", ".pg-generate-images a", async function (e) {
    e.preventDefault();
    const $this = $(this);
    pg.flag_ajax = true;
    pg.post_id = $this.data("post-id");
    if (!$this.hasClass("processing")) {
      if (await spg_add_confirm("Bạn có chắc tạo gallery ảnh không?")) {
        xhr = $.ajax({
          url: pg.ajaxurl,
          type: "POST",
          data: {
            action: "pg_generate_gallery",
            post_id: pg.post_id,
          },
          dataType: "json",
          beforeSend: function () {
            $this.addClass("processing");
          },
          success: function (response) {
            const data = response.data;
            $this.removeClass("processing");
            if (response.success) {
              const html = data.html;
              pg.post_id = data.post_id;
              add_pg_popper(html);

              const object_wrapper = $(".pg-tab-item.pg-gallery-images");
              const object_content = object_wrapper.find(
                ".pg-tab-item-content",
              );
              pg_init_processbar(object_content);
              pg_generate_gallery(object_content);
            } else {
              if (data.message) {
                spg_add_notice(data.message);
              } else {
                spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
              }
            }
          },
          error: function (jqXHR, textStatus, errorThrown) {
            $this.removeClass("processing");
            spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
          },
        });
      }
    }
  });

  function pg_generate_gallery(object_content) {
    xhr = $.ajax({
      url: pg.ajaxurl,
      type: "POST",
      data: {
        action: "pg_generate_handle_insert_gallery",
        post_id: pg.post_id,
      },
      dataType: "json",
      success: async function (response) {
        const data = response.data;
        if (response.success) {
          if (pg.flag_ajax) {
            if (data.done === false) {
              pg_set_processbar(object_content, data.percent);
              setTimeout(function () {
                pg_generate_gallery(object_content);
              }, 10000);
            } else {
              const content = data.content;
              const images = data.images;
              if (images !== null && typeof images === "object") {
                await pg_render_checkbox_list_images(
                  "#pg-field-list-images",
                  images,
                  "pg-thumbnail-image-id[]",
                  "checkbox",
                );

                $("#pg-field-list-images ul").sortable({
                  placeholder: "ui-state-highlight",
                });
                $("#pg-field-list-images ul input").prop("checked", true);
                jQuery("#pg-generate-upload-content-images").prop(
                  "disabled",
                  false,
                );
                pg_handle_error(object_content);
              } else if (content !== null) {
                pg_update_editor("pg-article-content", content);
                jQuery("#pg-generate-upload-content-images").prop(
                  "disabled",
                  false,
                );
                pg_handle_error(object_content);
              }
            }
          } else {
            pg_handle_error(object_content);
          }
        } else {
          if (data.message) {
            message = data.message;
          } else {
            message = "Đã có lỗi xảy ra";
          }
          pg_handle_error(object_content, message);
        }
      },
      error: function (jqXHR, textStatus, errorThrown) {
        message = "The following error occured: " + textStatus;
        pg_handle_error(object_content, message);
      },
    });
  }

  $(document).on(
    "click",
    "#pg-generate-upload-content-images",
    async function (e) {
      e.preventDefault();
      const $this = $(this);
      pg.flag_ajax = true;
      const type = $this.data("type");
      let post_data = {
        action: "pg_generate_upload_insert_images",
        post_id: $this.data("post-id"),
      };
      jQuery("#pg-generate-upload-content-images").prop("disabled", true);
      const object_content = $(".pg-tab-item.pg-insert-content-images");
      check_progress = true;
      var images = [];
      allChecked = true;
      $('input[name="pg-thumbnail-image-id[]"]').each(function () {
        if (!this.checked) {
          allChecked = false;
        } else {
          images.push($(this).val());
        }
      });
      post_data.images = images;
      if (!allChecked) {
        if (
          !(await spg_add_confirm(
            "Bạn có chắc là không chọn hết tất cả hình ảnh không?",
          ))
        ) {
          check_progress = false;
        }
      }
      if (!$this.hasClass("processing") && check_progress) {
        xhr = $.ajax({
          url: pg.ajaxurl,
          type: "POST",
          data: post_data,
          dataType: "json",
          beforeSend: function () {
            pg_init_processbar(object_content);
          },
          success: function (response) {
            $this.removeClass("processing");
            if (response.success) {
              pg_generate_handle_upload_images(object_content);
            } else {
              spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
              jQuery("#pg-generate-upload-content-images").prop(
                "disabled",
                false,
              );
            }
          },
          error: function (jqXHR, textStatus, errorThrown) {
            $this.removeClass("processing");
            spg_add_notice("Lỗi hệ thống! Vui lòng thử lại sau");
            jQuery("#pg-generate-upload-content-images").prop(
              "disabled",
              false,
            );
          },
        });
      } else {
        jQuery("#pg-generate-upload-content-images").prop("disabled", false);
      }
    },
  );

  function pg_generate_handle_upload_images(object_content) {
    xhr = $.ajax({
      url: pg.ajaxurl,
      type: "POST",
      data: {
        action: "pg_generate_handle_upload_images",
        post_id: pg.post_id,
      },
      dataType: "json",
      success: async function (response) {
        const data = response.data;
        if (response.success) {
          if (pg.flag_ajax) {
            if (data.done === false) {
              pg_set_processbar(object_content, data.percent);
              setTimeout(function () {
                pg_generate_handle_upload_images(object_content);
              }, 5000);
            } else {
              spg_add_notice(data.message);
              if (data.redirect) {
                window.location.href = data.redirect;
              }
              pg_handle_error(object_content);
            }
          } else {
            pg_handle_error(object_content);
          }
        } else {
          if (data.message) {
            message = data.message;
          } else {
            message = "Đã có lỗi xảy ra";
          }
          jQuery("#pg-generate-upload-content-images").prop("disabled", false);
          pg_handle_error(object_content, message);
        }
      },
      error: function (jqXHR, textStatus, errorThrown) {
        message = "The following error occured: " + textStatus;
        pg_handle_error(object_content, message);
        jQuery("#pg-generate-upload-content-images").prop("disabled", false);
      },
    });
  }

  function pg_render_checkbox_list_images(
    container,
    data,
    name = "meta_title",
    type = "radio",
  ) {
    let html = "<ul>";
    for (const [key, value] of Object.entries(data)) {
      html += `
          <li>
            <label>
              <input type="${type}" name="${name}" class="${name}" value="${key}">
              ${value}
            </label>
          </li>
        `;
    }
    html += "</ul>";

    $(container).html(html);
  }

  function pg_gen_processsing() {
    if ($(".pg-gen-processing").length > 0) {
      const post_ids = $(".pg-gen-processing")
        .map(function () {
          return $(this).data("post-id");
        })
        .get();
      if (post_ids.length > 0) {
        $.ajax({
          url: pg.ajaxurl,
          type: "post",
          data: {
            action: "pg_gen_processsing_status",
            post_ids: post_ids,
          },
          success: function (response) {
            let data = response.data;
            if (response.success) {
              let data = response.data;
              $.each(data, function (postId, html) {
                $(
                  '.pg-gen-processing[data-post-id="' + postId + '"]',
                ).replaceWith(html);
              });
            }
            setTimeout(pg_gen_processsing, 10000);
          },
          error: function (jqXHR, textStatus, errorThrown) {
            setTimeout(pg_gen_processsing, 10000);
          },
        });
      }
    }
  }
  pg_gen_processsing();

  function pg_refresh_media_list_status() {
    const rows = $(".pg-media-list-status[data-post-id]");
    if (rows.length === 0) {
      return;
    }

    $.post(pg.ajaxurl, {
      action: "pg_partner_media_list_status",
      nonce: pg.mediaListStatusNonce,
      post_ids: rows.map(function () {
        return $(this).data("post-id");
      }).get(),
    }, null, "json").done(function (response) {
      if (response && response.success) {
        $.each(response.data, function (postId, html) {
          rows.filter('[data-post-id="' + postId + '"]').replaceWith(html);
        });
      }
    }).always(function () {
      setTimeout(pg_refresh_media_list_status, 10000);
    });
  }
  setTimeout(pg_refresh_media_list_status, 10000);
});
