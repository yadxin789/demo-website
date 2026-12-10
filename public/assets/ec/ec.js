document.addEventListener('DOMContentLoaded', function () {
    var toggle = document.getElementById('ecSidebarToggle');
    var sidebar = document.getElementById('ecSidebar');
    if (toggle && sidebar) {
        toggle.addEventListener('click', function () {
            sidebar.classList.toggle('open');
        });
    }
});
