<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta
      name="viewport"
      content="width=device-width, initial-scale=1, shrink-to-fit=no"
    />
    <meta name="description" content="" />
    <meta name="author" content="" />
    <meta name="csrf-token" content="<?= csrf_hash() ?>" />
    <meta name="csrf-header" content="<?= csrf_header() ?>" />
    <meta name="csrf-name" content="<?= csrf_token() ?>" />
    <title>Magang PT Semen Padang</title>
    <!-- Favicon-->
    <link rel="shortcut icon" href="<?= base_url('assets/img/SP_logo.png'); ?>" type="image/png">
    <!-- Bootstrap Icons-->
    <!-- <link
      href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.5.0/font/bootstrap-icons.css"
      rel="stylesheet"
    /> -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <!-- fontAwesome Icon -->
     <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />

    <!-- Google fonts-->
    <link
      href="https://fonts.googleapis.com/css?family=Merriweather+Sans:400,700"
      rel="stylesheet"
    />
    <link
      href="https://fonts.googleapis.com/css?family=Merriweather:400,300,300italic,400italic,700,700italic"
      rel="stylesheet"
      type="text/css"
    />
    <!-- SimpleLightbox plugin CSS-->
    <link
      href="https://cdnjs.cloudflare.com/ajax/libs/SimpleLightbox/2.1.0/simpleLightbox.min.css"
      rel="stylesheet"
    />
    <!-- Core theme CSS (includes Bootstrap)-->
    <link href="<?= base_url();?>/css/styles.css" rel="stylesheet" />
    <!-- jQuery -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>

    <!-- Backstretch -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-backstretch/2.1.18/jquery.backstretch.min.js"></script>

     <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <!-- Select2 Bootstrap 4 theme -->
    <link href="https://cdn.jsdelivr.net/npm/@ttskch/select2-bootstrap4-theme@1.5.2/dist/select2-bootstrap4.min.css" rel="stylesheet" />

    <!-- Select2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <!-- Bootstrap -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>



    

    
    <style>
    .wa-float {
        position: fixed;
        width: 60px;
        height: 60px;
        bottom: 20px;
        right: 20px;
        background-color: #25d366;
        color: #FFF;
        border-radius: 50px;
        text-align: center;
        box-shadow: 2px 2px 3px #999;
        z-index: 100;
        display: flex;
        justify-content: center;
        align-items: center;
    }

    .wa-float img {
        width: 38px;
        height: 38px;
    }
    </style>

  </head>
  <body id="page-top">
  <?php
    $phone = '6285381676020';
    if (logged_in()) {
        $nama  = user()->fullname ?? user()->username ?? '';
        $email = user()->email ?? '';
        $pesan = "Halo, saya ingin bertanya.\nNama: $nama\nEmail: $email\nPesan: ";
    } else {
        $pesan = "Halo, saya ingin bertanya.\nNama:\nEmail:\nPesan:";
    }
    $text = rawurlencode($pesan);
    $waLink = "https://api.whatsapp.com/send?phone=$phone&text=$text";
    ?>
    <a href="<?= $waLink ?>" class="wa-float" target="_blank" title="Hubungi via WhatsApp">
        <img src="https://img.icons8.com/color/48/000000/whatsapp--v1.png" alt="WhatsApp">
    </a>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Navigation-->

    <?= $this->include('navbar') ?>
    

    <!-- Content -->
    <?= $this->renderSection('content'); ?>


    <!-- Footer -->
    <?= $this->include('footer') ?>
    
    <script>
      // Kirim variabel PHP ke JS global
      window.forceScrolled = <?= isset($force_scrolled) && $force_scrolled ? 'true' : 'false' ?>;
    </script>

    <!-- Bootstrap core JS-->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SimpleLightbox plugin JS-->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/SimpleLightbox/2.1.0/simpleLightbox.min.js"></script>
    <!-- Core theme JS-->
    <script src="<?= base_url();?>/js/scripts.js"></script>
    <script>
      (function () {
        var tokenMeta = document.querySelector('meta[name="csrf-token"]');
        var headerMeta = document.querySelector('meta[name="csrf-header"]');
        var nameMeta = document.querySelector('meta[name="csrf-name"]');
        if (!tokenMeta) return;
        var csrfToken = tokenMeta.getAttribute('content');
        var csrfHeader = headerMeta ? headerMeta.getAttribute('content') : 'X-CSRF-TOKEN';
        var csrfName = nameMeta ? nameMeta.getAttribute('content') : 'csrf_test_name';

        if (window.jQuery) {
          var headers = {};
          headers[csrfHeader] = csrfToken;
          window.jQuery.ajaxSetup({ headers: headers });
        }

        if (window.fetch) {
          var origFetch = window.fetch;
          window.fetch = function (input, init) {
            init = init || {};
            var method = (init.method || (input && input.method) || 'GET').toUpperCase();
            var url = typeof input === 'string' ? input : (input && input.url) || '';
            var isSameOrigin = !/^https?:\/\//i.test(url) || url.indexOf(window.location.origin) === 0;
            if (isSameOrigin && method !== 'GET' && method !== 'HEAD' && method !== 'OPTIONS') {
              var h = new Headers(init.headers || (input && input.headers) || {});
              if (!h.has(csrfHeader)) h.set(csrfHeader, csrfToken);
              init.headers = h;
            }
            return origFetch.call(this, input, init);
          };
        }

        document.addEventListener('submit', function (e) {
          var form = e.target;
          if (!form || !form.method || form.method.toUpperCase() !== 'POST') return;
          if (!form.querySelector('input[name="' + csrfName + '"]')) {
            var inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = csrfName;
            inp.value = csrfToken;
            form.appendChild(inp);
          }
        }, true);
      })();
    </script>
    
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />

    <script>
$(document).ready(function() {
  $('#keyword').select2({
    theme: 'bootstrap-5',
    tags: true,
    tokenSeparators: [','],
    placeholder: "Pilih atau tambah kata kunci",
    allowClear: true,
    dropdownParent: $('#modalPendaftaranPenelitian'),
    createTag: function(params) {
      var term = $.trim(params.term);
      if (term === '') return null;
      return {
        id: term,     
        text: term,   
        newTag: true  
      };
    }
  });
});

    </script>
    <!-- * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *-->
    <!-- * *                               SB Forms JS                               * *-->
    <!-- * * Activate your form at https://startbootstrap.com/solution/contact-forms * *-->
    <!-- * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *-->
    <!-- <script src="https://cdn.startbootstrap.com/sb-forms-latest.js"></script> -->
  </body>
</html>
