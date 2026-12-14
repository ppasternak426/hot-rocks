/* global document */
document.querySelectorAll('select[name="service"]').forEach((select) => {
  if (!select.form.elements.namedItem("minutes")) return;
  function fillDefaults() {
    const option = select.selectedOptions[0];
    if (!option) return;
    for (const field of ["price", "minutes", "quantity"]) {
      select.form.elements.namedItem(field).value = option.dataset[field];
    }
  }
  select.addEventListener("change", fillDefaults);
  if (!select.form.elements.namedItem("minutes").value) fillDefaults();
});
