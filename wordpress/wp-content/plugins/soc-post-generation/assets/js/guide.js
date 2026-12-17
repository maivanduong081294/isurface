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
  const addNew = document.querySelector(".wrap > .page-title-action");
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

  function selectTab(tab, focus) {
    tabs.forEach((item) => {
      const selected = item === tab;
      item.setAttribute("aria-selected", selected);
      item.tabIndex = selected ? 0 : -1;
      document.getElementById(item.getAttribute("aria-controls")).hidden =
        !selected;
    });
    body.scrollTop = 0;
    if (focus) tab.focus();
  }

  tabs.forEach((tab, index) => {
    tab.addEventListener("click", () => selectTab(tab));
    tab.addEventListener("keydown", (event) => {
      const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
      if (!step) return;
      event.preventDefault();
      selectTab(tabs[(index + step + tabs.length) % tabs.length], true);
    });
  });

  /** Ô trên trang cấu hình ứng với data-field, null nếu ô đang không có trên trang. */
  function findField(name) {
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

  function setField(field, value) {
    field.value = value;
    field.dispatchEvent(new Event("input", { bubbles: true }));
    field.dispatchEvent(new Event("change", { bubbles: true }));
  }

  async function copy(source) {
    try {
      await navigator.clipboard.writeText(source.value);
    } catch (error) {
      source.select();
      if (!document.execCommand("copy")) {
        notify("Không sao chép được. Hãy bấm Ctrl+C.", true);
        return;
      }
    }
    notify("Đã sao chép.");
  }

  function fill(button) {
    const source = document.getElementById(button.dataset.guideFill);
    const field = findField(button.dataset.field);
    if (!field) {
      notify(
        "Không thấy ô này trên trang. Hãy bật tính năng hoặc thêm CPT tương ứng, lưu cấu hình rồi thử lại.",
        true
      );
      return;
    }
    const current = field.value.trim();
    if (
      current &&
      current !== source.value.trim() &&
      !window.confirm("Ô này đã có nội dung. Thay bằng mẫu?")
    ) {
      return;
    }
    setField(field, source.value);
    notify(
      field.id === "pg-test-prompt"
        ? 'Đã điền vào khung "Test tạo ảnh".'
        : "Đã điền. Nhớ lưu cấu hình."
    );
  }

  function fillAll(panel) {
    let filled = 0;
    panel.querySelectorAll("[data-guide-fill]").forEach((button) => {
      const field = findField(button.dataset.field);
      if (field && !field.value.trim()) {
        setField(
          field,
          document.getElementById(button.dataset.guideFill).value
        );
        filled++;
      }
    });
    notify(
      filled
        ? `Đã điền ${filled} ô. Nhớ lưu cấu hình.`
        : "Không có ô trống nào để điền."
    );
  }

  dialog.addEventListener("click", (event) => {
    const button = event.target.closest("button");
    if (!button) return;
    if (button.dataset.guideCopy) {
      copy(document.getElementById(button.dataset.guideCopy));
    } else if (button.dataset.guideFill) {
      fill(button);
    } else if (button.dataset.guideFillAll) {
      fillAll(button.closest('[role="tabpanel"]'));
    }
  });
})();
