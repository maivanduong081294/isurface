/** Hộp thoại "Cài model" trên danh sách API: thêm, xóa, sắp thứ tự và đối chiếu với model nhà cung cấp đang mở. */
(() => {
  const form = document.querySelector("#pg-ai-models form");
  if (!form) return;
  const template = document.getElementById("pg-model-row");
  const status = form.querySelector("[data-status]");
  const groups = [...form.querySelectorAll("[data-group]")];
  let available = null;

  const tabs = [...form.querySelectorAll('[role="tab"]')];
  const select = (tab, focus) => {
    tabs.forEach((item) => {
      const on = item === tab;
      item.setAttribute("aria-selected", on);
      item.tabIndex = on ? 0 : -1;
      document.getElementById(item.getAttribute("aria-controls")).hidden = !on;
    });
    if (focus) tab.focus();
  };
  tabs.forEach((tab, index) => {
    tab.addEventListener("click", () => select(tab));
    tab.addEventListener("keydown", (event) => {
      const step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[event.key];
      if (!step) return;
      event.preventDefault();
      select(tabs[(index + step + tabs.length) % tabs.length], true);
    });
  });

  const isImage = (text) => /image|banana/i.test(text);
  /** Model đang có của nhà cung cấp, đúng loại chữ hoặc hình của nhóm. */
  const known = (key) => (available ? available[key.startsWith("agnes") ? "agnes" : "gemini"].filter((name) => isImage(name) === isImage(key)) : []);

  const listOf = (group) => group.querySelector(".pg-model-list");

  const refresh = (group) => {
    const rows = [...listOf(group).children];
    const names = known(group.dataset.group);
    const first = rows.map((row) => row.querySelector("input").value.trim()).find(Boolean);
    document.getElementById(group.getAttribute("aria-labelledby")).querySelector("[data-current]").textContent = first || form.dataset.empty;
    rows.forEach((row, index) => {
      row.querySelector('[data-move="-1"]').disabled = index === 0;
      row.querySelector('[data-move="1"]').disabled = index === rows.length - 1;
      const name = row.querySelector("input").value.trim().replace(/^models\//i, "");
      const state = row.querySelector(".pg-model-state");
      const checked = names.length > 0 && name !== "";
      const found = names.includes(name);
      state.textContent = checked ? (found ? form.dataset.ok : form.dataset.missing) : "";
      state.classList.toggle("is-missing", checked && !found);
    });
  };

  const addRow = (group, value) => {
    const row = template.content.firstElementChild.cloneNode(true);
    const input = row.querySelector("input");
    input.name = `models[${group.dataset.group}][]`;
    input.value = value;
    input.setAttribute("list", `pg-model-options-${group.dataset.group}`);
    listOf(group).append(row);
    return input;
  };

  const fill = (group, names) => {
    listOf(group).replaceChildren();
    names.forEach((name) => addRow(group, name));
    refresh(group);
  };

  groups.forEach((group) => {
    fill(group, [...listOf(group).querySelectorAll("input")].map((input) => input.value));

    group.addEventListener("input", () => refresh(group));
    group.addEventListener("click", (event) => {
      const button = event.target.closest("button");
      if (!button) return;
      const row = button.closest("li");
      if (button.matches("[data-add]")) {
        const input = addRow(group, "");
        refresh(group);
        input.focus();
      } else if (button.matches("[data-reset]")) {
        fill(group, JSON.parse(group.dataset.default));
      } else if (button.matches("[data-remove]")) {
        const next = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        refresh(group);
        (next ? next.querySelector("[data-remove]") : group.querySelector("[data-add]")).focus();
      } else if (button.matches("[data-move]")) {
        if (button.dataset.move === "-1") row.previousElementSibling.before(row);
        else row.nextElementSibling.after(row);
        refresh(group);
        // Tới đầu hoặc cuối thì nút vừa bấm bị khóa, chuyển sang nút còn lại.
        (button.disabled ? row.querySelector("[data-move]:not(:disabled)") : button)?.focus();
      }
    });
  });

  form.querySelector("[data-check]").addEventListener("click", async (event) => {
    const button = event.currentTarget;
    button.disabled = true;
    status.textContent = form.dataset.loading;
    let data = null;
    try {
      const body = new URLSearchParams({ action: "pg_list_ai_models", _ajax_nonce: form.elements._wpnonce.value });
      const response = await fetch(form.dataset.ajax, { method: "POST", credentials: "same-origin", body });
      const result = await response.json();
      if (result.success) data = result.data;
    } catch (error) {
      data = null;
    }
    button.disabled = false;
    available = data || { gemini: [], agnes: [] };
    const failed = [["Gemini", available.gemini], ["Agnes", available.agnes]].filter(([, names]) => !names.length).map(([label]) => label);
    status.textContent = failed.length ? form.dataset.failed.replace("%s", failed.join(", ")) : form.dataset.done;
    groups.forEach((group) => {
      const key = group.dataset.group;
      const names = known(key).filter((name) => isImage(key) || key === "agnes" || name.includes("lite") === (key === "lite"));
      group.querySelector("datalist").replaceChildren(...names.map((name) => new Option(name, name)));
      refresh(group);
    });
  });

  form.addEventListener("submit", () => {
    form.querySelector('[type="submit"]').disabled = true;
  });
  window.addEventListener("pageshow", () => {
    form.querySelector('[type="submit"]').disabled = false;
  });
})();
