(function () {
  const dialog = document.getElementById("pg-guide");
  const heading = document.querySelector(".wrap h1");
  if (!dialog || !heading || !dialog.showModal) return;

  const message = dialog.querySelector(".pg-guide-message");
  const body = dialog.querySelector(".pg-guide-body");
  const tabs = [...dialog.querySelectorAll('[role="tab"]')];
  let messageTimer;

  const opener = document.createElement("button");
  opener.type = "button";
  opener.className = "page-title-action pg-guide-open";
  opener.textContent = "Hướng dẫn";
  const addNew = [
    ...document.querySelectorAll(".wrap > .page-title-action"),
  ].pop();
  (addNew || heading).after(opener);
  opener.addEventListener("click", () => dialog.showModal());

  dialog
    .querySelector(".pg-guide-close")
    .addEventListener("click", () => dialog.close());
  // Bấm ra nền bên ngoài popup thì đóng.
  dialog.addEventListener("mousedown", (event) => {
    if (event.target === dialog) dialog.close();
  });

  function notify(text, isError) {
    clearTimeout(messageTimer);
    message.textContent = text;
    message.classList.toggle("is-error", !!isError);
    message.hidden = false;
    messageTimer = setTimeout(() => (message.hidden = true), 6000);
  }

  const resting = new WeakMap();

  /** Hiện kết quả ngay trên nút vừa bấm rồi trả nút về như cũ. state: "busy", "done", "info", "error"; rỗng = trả về ngay. */
  function mark(button, state, text) {
    const saved = resting.get(button) || {
      html: button.innerHTML,
      minWidth: button.style.minWidth,
    };
    clearTimeout(saved.timer);
    button.classList.remove("is-busy", "is-done", "is-info", "is-error");
    if (!state) {
      button.innerHTML = saved.html;
      button.style.minWidth = saved.minWidth;
      resting.delete(button);
      return;
    }
    if (!resting.has(button)) button.style.minWidth = `${button.offsetWidth}px`;
    resting.set(button, saved);
    void button.offsetWidth; // Bấm lại liên tiếp thì hiệu ứng chạy lại từ đầu.
    button.classList.add(`is-${state}`);
    if (text) {
      const icon = document.createElement("span");
      const icons = { done: "yes", info: "info-outline", error: "warning" };
      icon.className = `dashicons dashicons-${icons[state]}`;
      icon.setAttribute("aria-hidden", "true");
      button.replaceChildren(icon, text);
    }
    if (state !== "busy") saved.timer = setTimeout(() => mark(button, ""), 2500);
  }

  function selectTab(tab, focus) {
    tabs.forEach((item) => {
      const selected = item === tab;
      item.setAttribute("aria-selected", selected);
      item.tabIndex = selected ? 0 : -1;
      document.getElementById(item.getAttribute("aria-controls")).hidden =
        !selected;
    });
    body.scrollTop = 0;
    tab.scrollIntoView({ block: "nearest", inline: "nearest" });
    if (focus) tab.focus();
  }

  tabs.forEach((tab, index) => {
    tab.addEventListener("click", () => selectTab(tab));
    tab.addEventListener("keydown", (event) => {
      const step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[
        event.key
      ];
      if (!step) return;
      event.preventDefault();
      selectTab(tabs[(index + step + tabs.length) % tabs.length], true);
    });
  });

  /** Ô trên trang cấu hình ứng với data-field, null nếu không có hoặc khung của ô đang bị ẩn. */
  function findField(name) {
    const field = queryField(name);
    return field && !field.closest(".spg-box-hidden") ? field : null;
  }

  function queryField(name) {
    if (name.startsWith("#")) return document.querySelector(name);
    const [type, key] = name.split(":");
    if (!key) {
      return document.querySelector(`textarea[name="${CSS.escape(name)}"]`);
    }
    const select = [
      ...document.querySelectorAll(
        'select[name^="pg_site_targets["][name$="[post_type]"]'
      ),
    ].find((item) => item.value === type);
    return select
      ? document.querySelector(
          `textarea[name="${CSS.escape(
            select.name.replace("[post_type]", `[${key}]`)
          )}"]`
        )
      : null;
  }

  /** Mẫu của nút điền. Ô bối cảnh ảnh của hai bộ lấy mẫu theo "Kiểu ảnh" đang chọn. */
  function sourceOf(button) {
    const infographic =
      button.dataset.look === "photo" && currentLook() === "infographic";
    return document.getElementById(
      infographic ? "pg-guide-img_infographic" : button.dataset.guideFill
    );
  }

  function currentLook() {
    const look = document.querySelector('select[name="pg_image_look_post"]');
    if (!look) return "";
    return look.value === "infographic" ? "infographic" : "photo";
  }

  /** Câu hỏi xác nhận nếu bộ prompt không khớp "Nơi đăng bài", rỗng nếu khớp. */
  function setMismatch(panel) {
    const set = panel.querySelector("[data-guide-set]");
    const types = [
      ...document.querySelectorAll(
        'select[name^="pg_site_targets["][name$="[post_type]"]'
      ),
    ].map((item) => item.value);
    return !set || !types.length || types.includes(set.dataset.guideSet)
      ? ""
      : `"Nơi đăng bài" của cấu hình này không có dòng ${set.dataset.label}, nên đây có thể là nhầm bộ. Vẫn điền?`;
  }

  function isFilled(field, value) {
    const plain = (text) => text.replace(/\r\n?/g, "\n").trim();
    return plain(field.value) === plain(value);
  }

  function setField(field, value) {
    field.value = value;
    field.dispatchEvent(new Event("input", { bubbles: true }));
    field.dispatchEvent(new Event("change", { bubbles: true }));
  }

  async function copy(button) {
    const source = document.getElementById(button.dataset.guideCopy);
    mark(button, "busy");
    try {
      await navigator.clipboard.writeText(source.value);
    } catch (error) {
      const details = source.closest("details");
      const wasOpen = details.open;
      details.open = true;
      source.select();
      if (!document.execCommand("copy")) {
        mark(button, "error", "Chưa sao chép");
        notify("Không sao chép được. Hãy bấm Ctrl+C.", true);
        return;
      }
      details.open = wasOpen;
      button.focus({ preventScroll: true });
    }
    mark(button, "done", "Đã sao chép");
    notify("Đã sao chép.");
  }

  function fill(button) {
    const source = sourceOf(button);
    const field = findField(button.dataset.field);
    if (!field) {
      mark(button, "error", "Không thấy ô");
      notify(
        "Không thấy ô này trên trang. Hãy bật nút cho phép của tính năng hoặc thêm CPT tương ứng rồi thử lại.",
        true
      );
      return;
    }
    const question =
      button.dataset.look === "infographic" && currentLook() === "photo"
        ? 'Mẫu này dành cho Infographic, còn "Kiểu ảnh" đang là Ảnh sản phẩm. Vẫn điền?'
        : setMismatch(button.closest('[role="tabpanel"]'));
    if (question && !window.confirm(question)) return;
    const current = field.value.trim();
    if (
      current &&
      current !== source.value.trim() &&
      !window.confirm("Ô này đã có nội dung. Thay bằng mẫu?")
    ) {
      return;
    }
    setField(field, source.value);
    // Đọc lại ô: chỉ báo xong khi mẫu đã thật sự nằm trong ô.
    if (!isFilled(field, source.value)) {
      mark(button, "error", "Chưa điền được");
      notify("Ô không nhận nội dung mẫu. Hãy sao chép rồi dán vào ô.", true);
      return;
    }
    mark(button, "done", "Đã điền");
    notify(
      field.id === "pg-test-prompt"
        ? 'Đã điền vào khung "Test tạo ảnh".'
        : "Đã điền. Nhớ lưu cấu hình."
    );
  }

  /** Điền cả bộ prompt; replace = true thì thay luôn những ô đã có nội dung. */
  function fillAll(button, replace) {
    const panel = button.closest('[role="tabpanel"]');
    const question = setMismatch(panel);
    if (question && !window.confirm(question)) return;
    const items = [...panel.querySelectorAll("[data-guide-fill]")].map(
      (item) => ({
        button: item,
        field: findField(item.dataset.field),
        value: sourceOf(item).value,
      })
    );
    const found = items.filter((item) => item.field);
    const used = found.filter(
      ({ field, value }) =>
        field.value.trim() && field.value.trim() !== value.trim()
    );
    if (
      replace &&
      used.length &&
      !window.confirm(
        `${used.length} ô đã có nội dung khác sẽ bị thay bằng mẫu. Tiếp tục?`
      )
    ) {
      return;
    }

    const targets = found.filter(
      (item) =>
        !item.field.value.trim() || (replace && used.includes(item))
    );
    targets.forEach((item) => {
      setField(item.field, item.value);
      if (isFilled(item.field, item.value)) mark(item.button, "done", "Đã điền");
    });
    if (targets.length) {
      mark(button, "done", `Đã điền ${targets.length} ô`);
    } else {
      mark(
        button,
        found.length ? "info" : "error",
        found.length ? "Không có ô cần điền" : "Không thấy ô"
      );
    }

    const missing = items.length - found.length;
    notify(
      (targets.length
        ? `Đã điền ${targets.length} ô. Nhớ lưu cấu hình.`
        : "Không có ô nào cần điền.") +
        (missing
          ? ` ${missing} ô không có trên trang: kiểm tra "Nơi đăng bài" đã có đúng loại nội dung và đã bật "Cho phép tạo Hình ảnh" chưa.`
          : ""),
      missing > 0
    );
  }

  dialog.addEventListener("click", (event) => {
    const button = event.target.closest("button");
    if (!button) return;
    if (button.dataset.guideTab) {
      selectTab(
        document.getElementById(`pg-guide-tab-${button.dataset.guideTab}`),
        true
      );
    } else if (button.dataset.guideCopy) {
      copy(button);
    } else if (button.dataset.guideFill) {
      fill(button);
    } else if (button.dataset.guideFillAll) {
      fillAll(button, button.dataset.guideFillAll === "replace");
    }
  });
})();
