const frontend_account = JSON.parse(document.currentScript.previousElementSibling.textContent);

(function () {
    var preview = document.getElementById('avPreview');
    var initial = document.getElementById('avInitial');
    var img     = document.getElementById('avImg');
    var colorBox = document.getElementById('colorBox');
    var photoBox = document.getElementById('photoBox');
    var photoInput = document.getElementById('photoInput');
    var remove = document.getElementById('removePhoto');
    var currentPhoto = frontend_account.currentPhoto;
    var chosenPhoto = null; // a photo picked but not saved yet

    function style() { return document.querySelector('input[name="avatar_style"]:checked').value; }
    function color() { return document.querySelector('input[name="avatar_color"]:checked').value; }

    function render() {
        var s = style();
        colorBox.classList.toggle('d-none', s !== 'initials');
        photoBox.classList.toggle('d-none', s !== 'photo');

        var src = chosenPhoto || ((remove && remove.checked) ? null : currentPhoto);
        if (s === 'photo' && src) {
            img.src = src;
            img.classList.remove('d-none');
            initial.classList.add('d-none');
        } else {
            img.classList.add('d-none');
            initial.classList.remove('d-none');
        }
        preview.style.background = color();
    }

    document.querySelectorAll('input[name="avatar_style"], .av-color').forEach(function (el) {
        el.addEventListener('change', render);
    });
    if (remove) remove.addEventListener('change', render);

    photoInput.addEventListener('change', function () {
        var f = photoInput.files && photoInput.files[0];
        if (!f) { chosenPhoto = null; render(); return; }
        var reader = new FileReader();
        reader.onload = function (e) { chosenPhoto = e.target.result; render(); };
        reader.readAsDataURL(f);
    });

    render();
})();
