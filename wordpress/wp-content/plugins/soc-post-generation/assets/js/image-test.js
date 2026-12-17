jQuery(function ($) {
  const box = $("#pg-image-test");
  const button = $("#pg-test-run");
  if (!button.length) {
    return;
  }

  const status = $("#pg-test-status");
  const product = $("#pg-test-product");

  function toggleStyle() {
    $("#pg-test-style-row").toggle(
      $("#pg-test-system").prop("checked") &&
        !product[0].files.length &&
        $("#pg-test-look").val() === "infographic",
    );
  }
  $("#pg-test-system, #pg-test-look").add(product).on("change", toggleStyle);
  toggleStyle();

  // Enter trong ô phong cách không được gửi form lưu cấu hình.
  $("#pg-test-style").on("keydown", function (e) {
    if (e.key === "Enter") {
      e.preventDefault();
    }
  });

  function showResult(data, provider, prompt) {
    const name = "test-" + Date.now() + "." + (data.src.match(/^data:image\/(\w+)/) || [])[1];
    $("<figure>", { css: { margin: 0, width: "360px", maxWidth: "100%" } })
      .append(
        $("<a>", { href: data.src, download: name, title: "Bấm để tải ảnh" }).append(
          $("<img>", { src: data.src, alt: prompt, css: { width: "100%", height: "auto", display: "block" } }),
        ),
        $("<figcaption>", { text: `${provider} · ${data.ratio} · ${data.seconds} giây`, css: { marginTop: "4px" } }),
        $("<figcaption>", { text: prompt.slice(0, 160), css: { color: "#646970" } }),
      )
      .prependTo("#pg-test-results");
  }

  button.on("click", function () {
    const prompt = $("#pg-test-prompt").val().trim();
    if (!prompt) {
      status.text("Hãy nhập prompt.");
      $("#pg-test-prompt").trigger("focus");
      return;
    }

    const provider = $("#pg-test-provider option:selected").text();
    const data = new FormData();
    data.append("action", "pg_test_image");
    data.append("pg_nonce", pg.ajaxNonce);
    data.append("partner_id", box.data("partner-id"));
    data.append("prompt", prompt);
    data.append("provider", $("#pg-test-provider").val());
    data.append("ratio", $("#pg-test-ratio").val());
    data.append("look", $("#pg-test-look").val());
    data.append("type", $("#pg-test-type").val());
    data.append("style", $("#pg-test-style").val());
    data.append("use_system", $("#pg-test-system").prop("checked") ? "1" : "0");
    data.append("use_watermark", $("#pg-test-watermark").prop("checked") ? "1" : "0");
    if (product[0].files.length) {
      data.append("product", product[0].files[0]);
    }

    const started = Date.now();
    const tick = () =>
      status.text(`Đang tạo ảnh... ${Math.round((Date.now() - started) / 1000)} giây`);
    const timer = setInterval(tick, 1000);
    tick();
    button.prop("disabled", true);

    $.ajax({
      url: pg.ajaxurl,
      type: "POST",
      data: data,
      processData: false,
      contentType: false,
      dataType: "json",
    })
      .done(function (response) {
        if (response && response.success) {
          status.text(response.data.note ? "Đã tạo xong, nhưng chưa in được chữ: " + response.data.note : "Đã tạo xong.");
          showResult(response.data, provider, prompt);
        } else {
          status.text("Lỗi: " + ((response && response.data && response.data.message) || "không rõ nguyên nhân"));
        }
      })
      .fail(function (xhr) {
        status.text(
          `Không nhận được kết quả (HTTP ${xhr.status}). Nếu đã chờ lâu, hosting có thể đã ngắt kết nối trước khi AI vẽ xong.`,
        );
      })
      .always(function () {
        clearInterval(timer);
        button.prop("disabled", false);
      });
  });
});
