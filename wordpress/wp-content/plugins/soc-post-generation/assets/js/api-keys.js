/** Danh sách API: nút Import, Export và hộp thoại của chúng. Máy chủ vẫn đọc và kiểm tra lại file khi gửi. */
(() => {
  const dialogs = [...document.querySelectorAll(".pg-key-dialog")];
  if (!dialogs.length) return;

  // WordPress không có hook để thêm nút cạnh tiêu đề danh sách.
  const heading = document.querySelector(".wrap .wp-heading-inline");
  let previous = document.querySelector(".wrap .page-title-action") || heading;
  dialogs.forEach((dialog) => {
    const button = document.createElement("button");
    button.type = "button";
    button.className = "page-title-action";
    button.textContent = dialog.dataset.button;
    button.setAttribute("aria-haspopup", "dialog");
    button.addEventListener("click", () => dialog.showModal());
    previous.after(" ", button);
    previous = button;
    dialog.querySelectorAll("[data-close]").forEach((close) => close.addEventListener("click", () => dialog.close()));
    dialog.addEventListener("mousedown", (event) => {
      // Chỉ đóng khi bấm ra ngoài khung, không phải vào phần lề bên trong.
      const box = dialog.getBoundingClientRect();
      const inside = event.clientX >= box.left && event.clientX <= box.right && event.clientY >= box.top && event.clientY <= box.bottom;
      if (event.target === dialog && !inside) dialog.close();
    });
  });
  // Tải file không rời trang, nên tự đóng hộp thoại.
  document.querySelector("#pg-key-export form").addEventListener("submit", () => {
    setTimeout(() => document.getElementById("pg-key-export").close());
  });

  const form = document.querySelector("#pg-key-import form");
  const input = form.querySelector('[name="csv"]');
  const drop = form.querySelector(".pg-bulk-drop");
  const card = form.querySelector(".pg-bulk-file");
  const status = document.getElementById("pg-key-status");

  // Giống parse_api_keys() ở máy chủ.
  const countKeys = (text) => {
    const cells = text.replace(/\u200b/g, "").split(/[,;|\t\r\n]+/);
    return new Set(cells.map((cell) => cell.replace(/^[\s"']+|[\s"']+$/g, "")).filter((cell) => /^(?=.*\d)[A-Za-z0-9._-]{20,200}$/.test(cell))).size;
  };
  const found = (count) => (count ? form.dataset.found.replace("%d", count) : form.dataset.none);
  const fileText = (buffer) => {
    const bytes = new Uint8Array(buffer);
    const encoding = bytes[0] === 0xff && bytes[1] === 0xfe ? "utf-16le" : bytes[0] === 0xfe && bytes[1] === 0xff ? "utf-16be" : "utf-8";
    return new TextDecoder(encoding).decode(buffer);
  };

  const pasted = document.getElementById("pg-key-text");
  const showPasted = () => {
    document.getElementById("pg-key-text-status").textContent = pasted.value.trim() ? found(countKeys(pasted.value)) : "";
  };
  pasted.addEventListener("input", showPasted);

  const show = async () => {
    const file = input.files[0];
    drop.hidden = !!file;
    card.hidden = !file;
    status.textContent = "";
    card.classList.remove("is-error");
    if (!file) return;
    card.querySelector(".pg-bulk-file-name").textContent = file.name;
    const count = countKeys(fileText(await file.arrayBuffer()));
    if (input.files[0] !== file) return; // Đã đổi sang file khác trong lúc đọc.
    status.textContent = found(count);
    card.classList.toggle("is-error", !count);
  };

  input.addEventListener("change", show);
  card.querySelector(".pg-bulk-file-remove").addEventListener("click", () => {
    input.value = "";
    show();
    input.focus();
  });
  ["dragenter", "dragover", "dragleave", "drop"].forEach((type) =>
    drop.addEventListener(type, (event) => {
      event.preventDefault();
      drop.classList.toggle("is-over", type === "dragenter" || type === "dragover");
      if (type === "drop" && event.dataTransfer.files.length) {
        input.files = event.dataTransfer.files;
        show();
      }
    })
  );
  form.addEventListener("submit", () => {
    form.querySelector('[type="submit"]').disabled = true;
  });
  window.addEventListener("pageshow", () => {
    form.querySelector('[type="submit"]').disabled = false;
    if (input.files.length) show();
    showPasted();
  });
})();
