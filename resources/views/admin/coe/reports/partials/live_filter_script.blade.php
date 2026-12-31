{{-- A wider filter clears the narrower ones: they belong to the course / examination left. --}}
<script>
document.getElementById('repFilters').addEventListener('change', function (e) {
    var narrower = { course: ['drive', 'service'], drive: ['service'] }[e.target.name] || [];
    narrower.forEach(function (name) { if (this.elements[name]) { this.elements[name].disabled = true; } }, this);
    this.submit();
});
</script>
