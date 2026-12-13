// Auto-dismiss flash messages.
document.querySelectorAll('.flash').forEach(function (el) {
    setTimeout(function () {
        el.remove();
    }, 5000);
});
