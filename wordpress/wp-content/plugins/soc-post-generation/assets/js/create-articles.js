/** Trang "Tạo bài hàng loạt": thẻ nguồn bài, đếm số bài, xem trước CSV. Máy chủ vẫn kiểm tra lại toàn bộ khi gửi. */
jQuery(function ($) {
  const form = document.getElementById("pg-bulk-form");
  if (!form) return;

  const one = (selector) => form.querySelector(selector);
  const all = (selector) => [...form.querySelectorAll(selector)];
  const text = JSON.parse(form.dataset.text);
  const columns = JSON.parse(form.dataset.columns);
  const format = (template, ...values) =>
    values.reduce(
      (result, value, index) => result.replace(new RegExp(`%${index + 1}\\$d|%d`), value),
      template
    );
  let csvRows = [];
  let dirty = false;
  let submitting = false;

  /* Thẻ */
  const tabs = all('[role="tab"]');
  const openTab = (tab, focus) => {
    tabs.forEach((item) => {
      const active = item === tab;
      item.setAttribute("aria-selected", String(active));
      item.tabIndex = active ? 0 : -1;
      document.getElementById(item.getAttribute("aria-controls")).hidden = !active;
    });
    if (focus) tab.focus();
  };
  tabs.forEach((tab, index) => {
    tab.addEventListener("click", () => openTab(tab));
    tab.addEventListener("keydown", (event) => {
      const next = {
        ArrowRight: (index + 1) % tabs.length,
        ArrowLeft: (index - 1 + tabs.length) % tabs.length,
        Home: 0,
        End: tabs.length - 1,
      }[event.key];
      if (next === undefined) return;
      event.preventDefault();
      openTab(tabs[next], true);
    });
  });

  /* Số bài */
  const update = () => {
    const types =
      form.dataset.isSite === "1" ? all('[name="post_types[]"]:checked').length : 1;
    const keywords = one('[name="keywords"]')
      .value.split("\n")
      .filter((line) => line.replace(/\|/g, "").trim()).length;
    const csvMulti = csvRows.filter((row) => !row.product && !row.source && !row.post_type).length;
    const products = $("#pg-create-products").val() || [];
    const items = {
      keywords: [keywords, keywords * types],
      csv: [csvRows.length, csvRows.length - csvMulti + csvMulti * types],
      products: [products.length, products.length],
      sources: [all('[name="sources[]"]:checked').length],
    };
    items.sources[1] = items.sources[0];

    let total = 0;
    Object.entries(items).forEach(([id, [count, articles]]) => {
      const badge = one(`[data-count="${id}"]`);
      const line = one(`[data-line="${id}"]`);
      if (!badge || !line) return;
      total += articles;
      badge.hidden = !count;
      badge.textContent = count;
      line.textContent =
        id === "keywords" && count && types > 1
          ? format(text.times, count, types, articles)
          : articles;
      line.parentElement.classList.toggle("has-items", articles > 0);
    });
    one("[data-total]").textContent = total;
    one(".pg-bulk-over").hidden = total <= Number(form.dataset.limit);
  };

  /* CSV: đọc giống parse_articles_csv() ở máy chủ. */
  const normalize = (name) =>
    name
      .normalize("NFD")
      .replace(/[̀-ͯ]/g, "")
      .replace(/đ/gi, "d")
      .toLowerCase()
      .replace(/[^a-z0-9]/g, "");

  const decode = (buffer) => {
    const bytes = new Uint8Array(buffer);
    const encoding =
      bytes[0] === 0xff && bytes[1] === 0xfe
        ? "utf-16le"
        : bytes[0] === 0xfe && bytes[1] === 0xff
          ? "utf-16be"
          : "utf-8";
    try {
      return new TextDecoder(encoding, { fatal: true }).decode(buffer);
    } catch (error) {
      throw new Error(text.encoding);
    }
  };

  const splitCsv = (content, delimiter) => {
    const rows = [[""]];
    let quoted = false;
    for (let i = 0; i < content.length; i++) {
      const char = content[i];
      const row = rows[rows.length - 1];
      if (quoted) {
        if (char !== '"') row[row.length - 1] += char;
        else if (content[i + 1] === '"') row[row.length - 1] += content[++i];
        else quoted = false;
      } else if (char === '"' && row[row.length - 1] === "") quoted = true;
      else if (char === delimiter) row.push("");
      else if (char === "\n") rows.push([""]);
      else if (char !== "\r") row[row.length - 1] += char;
    }
    return rows;
  };

  const parseCsv = (content) => {
    const headerLine = content.split(/[\r\n]/, 1)[0];
    const delimiter = [",", ";", "\t"].reduce((best, item) =>
      headerLine.split(item).length > headerLine.split(best).length ? item : best
    );
    const [header, ...lines] = splitCsv(content, delimiter);
    const names = header.map(normalize);
    const position = {};
    Object.entries(columns).forEach(([field, aliases]) => {
      position[field] = names.findIndex((name) => aliases.includes(name));
    });
    if (Math.max(position.keywords, position.product, position.source) < 0) {
      throw new Error(text.header);
    }

    const rows = [];
    lines.forEach((cells, index) => {
      const row = {};
      Object.entries(position).forEach(([field, at]) => {
        row[field] = (at < 0 ? "" : cells[at] || "").trim();
      });
      if (row.keywords || row.product || row.source) rows.push(row);
      else if (cells.join("").trim()) throw new Error(format(text.keyword, index + 2));
    });
    if (!rows.length) throw new Error(text.empty);
    return rows;
  };

  const csvInput = one('[name="csv"]');
  const drop = one(".pg-bulk-drop");
  const fileBox = one(".pg-bulk-file");
  const preview = one(".pg-bulk-preview");
  const imageText = (value) => {
    const items = value.split(/[\n|]/).map((item) => item.trim()).filter(Boolean);
    if (!items.length) return "–";
    return items.every((item) => item.toLowerCase() === "auto")
      ? text.auto
      : format(text.images, items.length);
  };

  const showCsv = async () => {
    const file = csvInput.files[0];
    const status = one("#pg-bulk-csv-status");
    csvRows = [];
    drop.hidden = !!file;
    fileBox.hidden = !file;
    preview.hidden = true;
    fileBox.classList.remove("is-error");
    if (file) {
      one(".pg-bulk-file-name").textContent = file.name;
      status.textContent = "";
      try {
        if (!/\.csv$/i.test(file.name) || file.size > 2 * 1024 * 1024) {
          throw new Error(text.type);
        }
        const rows = parseCsv(decode(await file.arrayBuffer()));
        if (csvInput.files[0] !== file) return; // Đã đổi sang file khác trong lúc đọc.
        csvRows = rows;
        status.textContent = format(text.rows, rows.length);
        const shown = rows.slice(0, 5);
        preview.querySelector("tbody").replaceChildren(
          ...shown.map((row) => {
            const line = document.createElement("tr");
            [
              row.keywords.split(/[\n|]/)[0] || "–",
              row.product || row.source || row.post_type || "–",
              row.category || "–",
              imageText(row.images),
            ].forEach((value) => {
              line.insertCell().textContent = value;
            });
            return line;
          })
        );
        one(".pg-bulk-preview-more").textContent =
          rows.length > shown.length ? format(text.more, rows.length - shown.length) : "";
        preview.hidden = false;
      } catch (error) {
        if (csvInput.files[0] !== file) return;
        fileBox.classList.add("is-error");
        status.textContent = error.message;
      }
    }
    update();
  };
  csvInput.addEventListener("change", showCsv);
  one(".pg-bulk-file-remove").addEventListener("click", () => {
    csvInput.value = "";
    showCsv();
    csvInput.focus();
  });
  ["dragenter", "dragover", "dragleave", "drop"].forEach((type) =>
    drop.addEventListener(type, (event) => {
      event.preventDefault();
      drop.classList.toggle("is-over", type === "dragenter" || type === "dragover");
      if (type === "drop" && event.dataTransfer.files.length) {
        csvInput.files = event.dataTransfer.files;
        dirty = true;
        showCsv();
      }
    })
  );

  /* Đổi cấu hình thì tải lại trang theo cấu hình đó. */
  const config = one('[name="config"]');
  // Lấy theo HTML, vì trình duyệt có thể tự khôi phục lựa chọn cũ khi tải lại trang.
  const currentConfig = [...config.options].find((item) => item.defaultSelected)?.value ?? config.value;
  config.addEventListener("change", (event) => {
    event.stopPropagation();
    if (dirty && !window.confirm(text.leave)) {
      config.value = currentConfig;
      return;
    }
    window.location.href = config.selectedOptions[0].dataset.url;
  });

  const changed = () => {
    dirty = true;
    update();
  };
  form.addEventListener("input", changed);
  form.addEventListener("change", changed);
  $("#pg-create-products").on("change", changed); // Ô tìm của WooCommerce phát sự kiện jQuery.

  // Enter trong ô Danh mục không được tự gửi form và bắt đầu viết.
  one('[name="category"]').addEventListener("keydown", (event) => {
    if (event.key === "Enter") event.preventDefault();
  });
  // Bấm hai lần không tạo trùng bài.
  form.addEventListener("submit", (event) => {
    if (submitting) event.preventDefault();
    submitting = true;
    form.classList.add("is-submitting");
  });
  const reset = () => {
    submitting = false;
    form.classList.remove("is-submitting");
    config.value = currentConfig;
    if (csvInput.files.length) showCsv();
    else update();
  };
  window.addEventListener("pageshow", reset);
  reset();
});
