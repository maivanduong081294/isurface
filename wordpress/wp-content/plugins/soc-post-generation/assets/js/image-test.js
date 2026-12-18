jQuery(function ($) {
  const box = $("#pg-image-test");
  const button = $("#pg-test-run");
  if (!button.length) {
    return;
  }

  const status = $("#pg-test-status");
  const product = $("#pg-test-product");
  const quick = $("#pg-test-quick");
  const samples = JSON.parse($("#pg-test-samples").text() || "{}");
  const sampleKeys = Object.keys(samples);

  function toggleStyle() {
    $("#pg-test-style-row").toggle(
      $("#pg-test-system").prop("checked") &&
        !product[0].files.length &&
        !$("#pg-test-product-ref").val().trim() &&
        $("#pg-test-look").val() === "infographic",
    );
  }
  $("#pg-test-system, #pg-test-look").add(product).on("change", toggleStyle);
  $("#pg-test-product-ref").on("input", toggleStyle);
  toggleStyle();

  // Enter trong các ô nhập không được gửi form lưu cấu hình.
  $("#pg-test-style, #pg-test-product-ref, #pg-test-count").on("keydown", function (e) {
    if (e.key === "Enter") {
      e.preventDefault();
    }
  });

  function showResult(data, provider, prompt) {
    const name = "test-" + Date.now() + "." + (data.src.match(/^data:image\/(\w+)/) || [])[1];
    const info = [provider, data.ratio, data.seconds + " giây", data.template].filter(Boolean).join(" · ");
    $("<figure>", { css: { margin: 0, width: "360px", maxWidth: "100%" } })
      .append(
        $("<a>", { href: data.src, download: name, title: "Bấm để tải ảnh" }).append(
          $("<img>", { src: data.src, alt: prompt, css: { width: "100%", height: "auto", display: "block" } }),
        ),
        $("<figcaption>", { text: info, css: { marginTop: "4px" } }),
        data.note ? $("<figcaption>", { text: "Chưa in được chữ: " + data.note, css: { color: "#b32d2e" } }) : null,
        $("<figcaption>", { text: (data.prompt || prompt).slice(0, 160), css: { color: "#646970" } }),
      )
      .prependTo("#pg-test-results");
  }

  /**
   * Gửi một lượt tạo ảnh. Luôn trả về Promise thành công: {ok, message}.
   * job.index: số thứ tự mẫu (test nhanh); job.autoPrompt: để máy chủ dựng prompt theo sản phẩm.
   */
  function sendTest(job) {
    const provider = $("#pg-test-provider option:selected").text();
    const data = new FormData();
    data.append("action", "pg_test_image");
    data.append("pg_nonce", pg.ajaxNonce);
    data.append("partner_id", box.data("partner-id"));
    data.append("prompt", job.prompt);
    data.append("provider", $("#pg-test-provider").val());
    data.append("ratio", $("#pg-test-ratio").val());
    data.append("look", $("#pg-test-look").val());
    data.append("type", $("#pg-test-type").val());
    data.append("style", $("#pg-test-style").val());
    data.append("use_system", $("#pg-test-system").prop("checked") ? "1" : "0");
    data.append("use_watermark", $("#pg-test-watermark").prop("checked") ? "1" : "0");
    data.append("product_ref", $("#pg-test-product-ref").val().trim());
    if (job.index !== undefined) {
      data.append("index", job.index);
    }
    if (job.autoPrompt) {
      data.append("auto_prompt", "1");
    }
    if (product[0].files.length) {
      data.append("product", product[0].files[0]);
    }

    return $.ajax({
      url: pg.ajaxurl,
      type: "POST",
      data: data,
      processData: false,
      contentType: false,
      dataType: "json",
    }).then(
      function (response) {
        if (response && response.success) {
          showResult(response.data, provider, job.prompt);
          return { ok: true, message: response.data.note ? "chưa in được chữ: " + response.data.note : "" };
        }
        return { ok: false, message: (response && response.data && response.data.message) || "không rõ nguyên nhân" };
      },
      function (xhr) {
        return $.Deferred().resolve({
          ok: false,
          message: `không nhận được kết quả (HTTP ${xhr.status}), hosting có thể đã ngắt kết nối trước khi AI vẽ xong`,
        });
      },
    );
  }

  /** Chạy các lượt tạo ảnh, tối đa 3 lượt cùng lúc, và báo tiến độ. */
  function runJobs(jobs) {
    const started = Date.now();
    let done = 0;
    let next = 0;
    const errors = [];
    const tick = () => {
      const seconds = Math.round((Date.now() - started) / 1000);
      status.text(
        jobs.length > 1
          ? `Đang tạo ${jobs.length} ảnh... xong ${done}/${jobs.length} · ${seconds} giây`
          : `Đang tạo ảnh... ${seconds} giây`,
      );
    };
    const timer = setInterval(tick, 1000);
    tick();
    button.add(quick).prop("disabled", true);

    const worker = () => {
      if (next >= jobs.length) {
        return $.Deferred().resolve().promise();
      }
      const job = jobs[next++];
      return sendTest(job).then(function (result) {
        done++;
        if (!result.ok || result.message) {
          errors.push(result.message);
        }
        tick();
        return worker();
      });
    };

    $.when(...Array.from({ length: Math.min(3, jobs.length) }, worker)).always(function () {
      clearInterval(timer);
      button.add(quick).prop("disabled", false);
      const seconds = Math.round((Date.now() - started) / 1000);
      if (!errors.length) {
        status.text(jobs.length > 1 ? `Đã tạo xong ${jobs.length} ảnh trong ${seconds} giây.` : "Đã tạo xong.");
      } else if (jobs.length === 1) {
        status.text((errors[0].startsWith("chưa in") ? "Đã tạo xong, nhưng " : "Lỗi: ") + errors[0]);
      } else {
        status.text(`Xong ${jobs.length - errors.length}/${jobs.length} ảnh trong ${seconds} giây. Lỗi: ${errors[0]}`);
      }
    });
  }

  button.on("click", function () {
    const prompt = $("#pg-test-prompt").val().trim();
    if (!prompt) {
      status.text("Hãy nhập prompt.");
      $("#pg-test-prompt").trigger("focus");
      return;
    }
    runJobs([{ prompt: prompt }]);
  });

  // Test nhanh: tự điền prompt mẫu, chọn kiểu ảnh có chữ, bật prompt hệ thống rồi tạo nhiều ảnh.
  quick.on("click", function () {
    const choice = $("#pg-test-sample").val();
    if (choice === "product" && !$("#pg-test-product-ref").val().trim()) {
      status.text("Hãy nhập ID hoặc SKU sản phẩm ở ô Sản phẩm trên site.");
      $("#pg-test-product-ref").trigger("focus");
      return;
    }
    const count = Math.min(12, Math.max(1, parseInt($("#pg-test-count").val(), 10) || 6));
    $("#pg-test-count").val(count);
    $("#pg-test-look").val("photo_text").trigger("change");
    $("#pg-test-system").prop("checked", true).trigger("change");

    // Số thứ tự liền nhau nên các ảnh khác mẫu chữ và bố cục; điểm bắt đầu ngẫu nhiên để mỗi lần bấm ra bộ khác.
    const base = Math.floor(Math.random() * 100000);
    const start = Number(localStorage.getItem("pgTestSample")) || 0;
    localStorage.setItem("pgTestSample", String(start + count));
    const jobs = Array.from({ length: count }, (_, i) => {
      if (choice === "product") {
        return { prompt: "", autoPrompt: true, index: base + i };
      }
      const key = choice === "next" ? sampleKeys[(start + i) % sampleKeys.length] : choice;
      return { prompt: samples[key] || "", index: base + i };
    });
    if (choice !== "product") {
      $("#pg-test-prompt").val(jobs[jobs.length - 1].prompt);
    }
    runJobs(jobs);
  });
});
