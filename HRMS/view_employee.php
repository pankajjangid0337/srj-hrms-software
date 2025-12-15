$(document).on("click", ".viewBtn", function() {
  const id = $(this).data("id");
  $.get("get_employees.php?id=" + id, function(data) {
    const emp = JSON.parse(data);
    // ...show details in Swal.fire...
  }).fail(function() {
    showToast('Failed to load employee details. Please try again.');
  });
});