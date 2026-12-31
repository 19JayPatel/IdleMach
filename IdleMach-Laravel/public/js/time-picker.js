/* Keep the named time input as the canonical HH:mm value for forms and previews. */
document.querySelectorAll('input[type="time"]').forEach(function (input) {
  const label = input.labels[0];
  const title = label?.textContent.trim() || input.name;
  const group = document.createElement("span");
  group.className = "form-control d-flex align-items-center px-1";
  group.classList.toggle("is-invalid", input.classList.contains("is-invalid"));
  input.before(group);
  input.classList.add("visually-hidden");

  function selector(part, placeholder, values) {
    const select = document.createElement("select");
    select.className = "border-0 bg-transparent text-center text-body p-0";
    select.style.cssText = "flex:1 1 auto;min-width:0;appearance:none;cursor:pointer";
    select.setAttribute("aria-label", title + " " + part);
    if (input.hasAttribute("aria-describedby")) {
      select.setAttribute("aria-describedby", input.getAttribute("aria-describedby"));
    }
    select.add(new Option(placeholder, ""));
    values.forEach(value => select.add(new Option(value, value)));
    group.append(select);
    return select;
  }

  const pad = value => String(value).padStart(2, "0");
  const hour = selector("hour", "hh", Array.from({length: 12}, (_, i) => pad(i + 1)));
  group.append(":");
  const minute = selector("minute", "mm", Array.from({length: 60}, (_, i) => pad(i)));
  const period = selector("AM or PM", "AM/PM", ["AM", "PM"]);
  period.style.flexGrow = "2";
  if (label && input.id) {
    hour.id = input.id + "-hour";
    label.htmlFor = hour.id;
  }

  function refresh() {
    const [h, m] = input.value.split(":");
    hour.value = h ? pad(Number(h) % 12 || 12) : "";
    minute.value = m || "";
    period.value = h ? (Number(h) < 12 ? "AM" : "PM") : "";
    group.classList.toggle("bg-body-secondary", input.disabled);
    for (const select of [hour, minute, period]) {
      select.disabled = input.disabled;
      select.required = input.required;
    }
  }

  function update() {
    const h = Number(hour.value) % 12 + (period.value === "PM" ? 12 : 0);
    input.value = hour.value && minute.value && period.value ? pad(h) + ":" + minute.value : "";
    input.dispatchEvent(new Event("input", {bubbles: true}));
    input.dispatchEvent(new Event("change", {bubbles: true}));
  }

  group.addEventListener("change", update);
  input.addEventListener("focus", () => hour.focus());
  input.addEventListener("time-refresh", refresh);
  input.form?.addEventListener("reset", () => queueMicrotask(refresh));
  refresh();
});
