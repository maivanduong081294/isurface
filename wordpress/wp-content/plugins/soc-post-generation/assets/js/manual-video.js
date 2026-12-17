jQuery(function ($) {
  const config = window.pgManualVideo;
  if (!config || typeof wp === "undefined" || !wp.media) return;

  $(document).on("click", ".pg-manual-video a", function (event) {
    event.preventDefault();
    if ($("#pg-manual-video-modal").length) return;

    const postId = Number($(this).data("post-id"));
    if (!postId) return;

    const $modal = $(`
      <div id="pg-manual-video-modal" class="pg-manual-video-modal" role="dialog" aria-modal="true" aria-labelledby="pg-manual-video-title">
        <div class="pg-manual-video-overlay"></div>
        <div class="pg-manual-video-panel">
          <div class="pg-manual-video-header">
            <h2 id="pg-manual-video-title">Tạo Video · Gemini Omni 1.2 Flash</h2>
            <button type="button" class="pg-manual-video-close button-link" aria-label="Đóng">✕</button>
          </div>
          <form id="pg-manual-video-form">
            <label for="pg-manual-duration">Thời lượng (giây)</label>
            <input id="pg-manual-duration" type="number" min="3" max="15" step="1" value="10" required />
            <label for="pg-manual-ratio">Tỉ lệ khung hình</label>
            <select id="pg-manual-ratio">
            <option value="16:9">16:9</option>
            <option value="9:16">9:16</option>
            </select>
            <label for="pg-manual-prompt">Prompt</label>
            <textarea id="pg-manual-prompt" rows="5" maxlength="10000" placeholder="Mô tả nội dung video muốn tạo..." required></textarea>
            <label>Video tham chiếu (không bắt buộc)</label>
            <div class="pg-manual-video-picker">
              <button class="button" id="pg-manual-pick-video" type="button">Chọn / tải video lên</button>
              <button class="button-link-delete" id="pg-manual-clear-video" type="button" hidden>Xóa</button>
            </div>
            <div id="pg-manual-video-preview" class="pg-manual-video-preview"></div>
            <label>Gallery hình ảnh tham chiếu (tối đa 8 ảnh, không bắt buộc)</label>
            <div class="pg-manual-video-picker">
              <button class="button" id="pg-manual-pick-images" type="button">Chọn / tải ảnh lên</button>
              <button class="button-link-delete" id="pg-manual-clear-images" type="button" hidden>Xóa tất cả</button>
            </div>
            <div id="pg-manual-images-preview" class="pg-manual-images-preview"></div>
            <div class="pg-manual-video-message" role="status" aria-live="polite"></div>
            <div class="pg-manual-video-actions">
              <button class="button pg-manual-video-close" type="button">Đóng</button>
              <button class="button button-primary" type="submit" id="pg-manual-video-submit">Tạo Video</button>
            </div>
          </form>
        </div>
      </div>
    `);

    $("body").append($modal);
    let videoId = 0;
    let imageIds = [];
    let busy = false;
    let videoFrame;
    let imageFrame;

    function close() {
      if (!busy) $modal.remove();
    }

    $modal.on(
      "click",
      ".pg-manual-video-close, .pg-manual-video-overlay",
      close,
    );
    $modal.on("click", "#pg-manual-pick-video", function () {
      if (!videoFrame) {
        videoFrame = wp.media({
          title: "Chọn hoặc upload video tham chiếu",
          library: { type: "video" },
          button: { text: "Dùng video này" },
          multiple: false,
        });
        videoFrame.on("select", function () {
          const selected = videoFrame.state().get("selection").first();
          if (!selected) return;
          const item = selected.toJSON();
          videoId = Number(item.id);
          $modal
            .find("#pg-manual-video-preview")
            .empty()
            .append(
              $("<video controls preload='metadata'>").attr("src", item.url),
              $("<p>").text(item.filename || item.title || "Video tham chiếu"),
            );
          $modal.find("#pg-manual-clear-video").prop("hidden", false);
        });
      }
      videoFrame.open();
    });

    $modal.on("click", "#pg-manual-clear-video", function () {
      videoId = 0;
      $modal.find("#pg-manual-video-preview").empty();
      $(this).prop("hidden", true);
    });

    $modal.on("click", "#pg-manual-pick-images", function () {
      if (!imageFrame) {
        imageFrame = wp.media({
          title: "Chọn hoặc upload ảnh tham chiếu",
          library: { type: "image" },
          button: { text: "Dùng các ảnh đã chọn" },
          multiple: true,
        });
        imageFrame.on("select", function () {
          const selected = imageFrame.state().get("selection").toJSON();
          if (selected.length > 8) {
            $modal
              .find(".pg-manual-video-message")
              .text("Chỉ chọn tối đa 8 ảnh.");
            return;
          }
          imageIds = selected.map((item) => Number(item.id));
          const $preview = $modal.find("#pg-manual-images-preview").empty();
          selected.forEach(function (item) {
            const url =
              item.sizes && item.sizes.thumbnail
                ? item.sizes.thumbnail.url
                : item.url;
            $preview.append(
              $("<img>")
                .attr("src", url)
                .attr("alt", item.title || "Ảnh tham chiếu"),
            );
          });
          $modal
            .find("#pg-manual-clear-images")
            .prop("hidden", !imageIds.length);
          $modal.find(".pg-manual-video-message").empty();
        });
      }
      imageFrame.open();
    });

    $modal.on("click", "#pg-manual-clear-images", function () {
      imageIds = [];
      $modal.find("#pg-manual-images-preview").empty();
      $(this).prop("hidden", true);
    });

    $modal.on("submit", "#pg-manual-video-form", function (event) {
      event.preventDefault();
      if (busy) return;

      const duration = Number($modal.find("#pg-manual-duration").val());
      const ratio = String($modal.find("#pg-manual-ratio").val());
      const prompt = String($modal.find("#pg-manual-prompt").val()).trim();
      const $message = $modal.find(".pg-manual-video-message");
      if (
        !Number.isInteger(duration) ||
        duration < 3 ||
        duration > 15 ||
        !prompt ||
        prompt.length > 10000
      ) {
        $message.text(
          "Vui lòng nhập prompt và thời lượng nguyên từ 3 đến 15 giây.",
        );
        return;
      }
      busy = true;
      $modal.find("button, input, textarea").prop("disabled", true);
      $message.text(
        "Đang gọi Gemini để tạo video. Vui lòng giữ cửa sổ này mở...",
      );

      $.ajax({
        url: config.ajaxurl,
        method: "POST",
        timeout: 650000,
        data: {
          action: "pg_manual_video_generate",
          nonce: config.nonce,
          post_id: postId,
          duration: duration,
          ratio: ratio,
          prompt: prompt,
          video_id: videoId,
          image_ids: imageIds,
        },
      })
        .done(function (response) {
          const data = response && response.data ? response.data : {};
          if (!response || !response.success) {
            $message.text(data.message || "Không tạo được video.");
            return;
          }
          const link = $("<a target='_blank' rel='noopener noreferrer'>")
            .attr("href", data.url)
            .text("Xem video đã tạo");
          $message
            .empty()
            .append(
              $("<strong>").text(data.message || "Đã tạo video thành công."),
              " ",
              link,
            );
          if (data.edit_url) {
            $message.append(
              " · ",
              $("<a target='_blank' rel='noopener noreferrer'>")
                .attr("href", data.edit_url)
                .text("Media Library"),
            );
          }
        })
        .fail(function (xhr, status) {
          const data = xhr.responseJSON && xhr.responseJSON.data;
          $message.text(
            (data && data.message) ||
              (status === "timeout"
                ? "Yêu cầu quá thời gian chờ. Kiểm tra Media Library trước khi thử lại."
                : "Kết nối thất bại khi tạo video."),
          );
        })
        .always(function () {
          busy = false;
          $modal.find("button, input, textarea").prop("disabled", false);
          $modal.find("#pg-manual-clear-video").prop("hidden", !videoId);
          $modal
            .find("#pg-manual-clear-images")
            .prop("hidden", !imageIds.length);
        });
    });

    $modal.find("#pg-manual-prompt").trigger("focus");
  });
});
