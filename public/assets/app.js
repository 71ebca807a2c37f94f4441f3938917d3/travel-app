(function () {
  "use strict";

  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement)) {
      return;
    }

    var message = null;
    if (event.submitter instanceof HTMLElement) {
      message = event.submitter.getAttribute("data-confirm");
    }
    if (!message) {
      message = form.getAttribute("data-confirm");
    }

    if (message && !window.confirm(message)) {
      event.preventDefault();
    }
  });

  var sidebar = document.getElementById("sidebar");
  var openButton = document.querySelector("[data-drawer-open]");
  var scrim = document.querySelector(".drawer-scrim");
  var drawerQuery = window.matchMedia("(max-width: 1023.98px)");
  var lastFocus = null;
  var drawerOpen = false;

  function focusableItems() {
    if (!(sidebar instanceof HTMLElement)) {
      return [];
    }
    return Array.prototype.slice.call(
      sidebar.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
      )
    ).filter(function (node) {
      return node instanceof HTMLElement && node.offsetParent !== null;
    });
  }

  function onDrawerKeydown(event) {
    if (event.key === "Escape") {
      event.preventDefault();
      closeDrawer();
      return;
    }

    if (event.key !== "Tab") {
      return;
    }

    var items = focusableItems();
    if (items.length === 0) {
      event.preventDefault();
      return;
    }

    var first = items[0];
    var last = items[items.length - 1];
    var active = document.activeElement;

    if (event.shiftKey && active === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && active === last) {
      event.preventDefault();
      first.focus();
    }
  }

  function openDrawer() {
    if (!drawerQuery.matches || !(openButton instanceof HTMLElement) || drawerOpen) {
      return;
    }

    lastFocus = document.activeElement;
    drawerOpen = true;
    document.body.classList.add("drawer-open");
    openButton.setAttribute("aria-expanded", "true");
    if (sidebar instanceof HTMLElement) {
      sidebar.setAttribute("role", "dialog");
      sidebar.setAttribute("aria-modal", "true");
    }
    if (scrim instanceof HTMLElement) {
      scrim.hidden = false;
    }
    document.addEventListener("keydown", onDrawerKeydown);

    var items = focusableItems();
    if (items.length > 0) {
      items[0].focus();
    }
  }

  function closeDrawer() {
    if (!drawerOpen) {
      return;
    }

    drawerOpen = false;
    document.body.classList.remove("drawer-open");
    if (openButton instanceof HTMLElement) {
      openButton.setAttribute("aria-expanded", "false");
    }
    if (sidebar instanceof HTMLElement) {
      sidebar.removeAttribute("role");
      sidebar.removeAttribute("aria-modal");
    }
    if (scrim instanceof HTMLElement) {
      scrim.hidden = true;
    }
    document.removeEventListener("keydown", onDrawerKeydown);

    if (lastFocus instanceof HTMLElement && document.contains(lastFocus)) {
      lastFocus.focus();
    } else if (openButton instanceof HTMLElement) {
      openButton.focus();
    }
  }

  if (openButton instanceof HTMLElement) {
    openButton.addEventListener("click", function () {
      if (drawerOpen) {
        closeDrawer();
      } else {
        openDrawer();
      }
    });
  }

  document.querySelectorAll("[data-drawer-close]").forEach(function (node) {
    node.addEventListener("click", closeDrawer);
  });

  drawerQuery.addEventListener("change", function (event) {
    if (!event.matches) {
      closeDrawer();
    }
  });

  var ticketForm = document.getElementById("ticket-form");
  if (!(ticketForm instanceof HTMLFormElement)) {
    return;
  }

  var result = document.getElementById("ticket-result");
  var errorBox = document.getElementById("ticket-error");
  var csrfMeta = document.querySelector('meta[name="csrf-token"]');
  var submitButton = ticketForm.querySelector('button[type="submit"]');
  var seatInput = ticketForm.querySelector('[name="nomor_kursi"]');
  var departureInput = ticketForm.querySelector('[name="keberangkatan_id"]');
  var tariffInput = ticketForm.querySelector('[name="tarif_dibayar"]');
  var passengerName = document.querySelector("[data-pax-nama]");
  var passengerPhone = document.querySelector("[data-pax-telepon]");
  var occupiedList = document.querySelector("[data-occupied-list]");
  var occupiedCount = document.querySelector("[data-occupied-count]");

  var context = {
    route: ticketForm.getAttribute("data-route") || "",
    date: ticketForm.getAttribute("data-date") || "",
    time: ticketForm.getAttribute("data-time") || "",
    issuedBy: ticketForm.getAttribute("data-issued-by") || ""
  };

  function setError(message) {
    if (errorBox) {
      errorBox.textContent = message;
    }
  }

  function setBusy(busy) {
    if (submitButton) {
      if (!submitButton.getAttribute("data-label")) {
        submitButton.setAttribute("data-label", submitButton.textContent || "Terbitkan tiket");
      }
      submitButton.textContent = busy
        ? "Menerbitkan..."
        : (submitButton.getAttribute("data-label") || "Terbitkan tiket");
      submitButton.disabled = busy;
    }
    if (busy) {
      ticketForm.setAttribute("aria-busy", "true");
    } else {
      ticketForm.removeAttribute("aria-busy");
    }
  }

  function clearChildren(node) {
    while (node.firstChild) {
      node.removeChild(node.firstChild);
    }
  }

  function makeElement(tag, className, text) {
    var node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    if (text !== undefined && text !== null) {
      node.textContent = String(text);
    }
    return node;
  }

  function formatRupiah(value) {
    var number = Number(value);
    if (!Number.isFinite(number)) {
      return "Rp 0";
    }
    return "Rp " + number.toLocaleString("id-ID", { maximumFractionDigits: 0 });
  }

  function formatIssuedAt() {
    return new Date().toLocaleString("id-ID", {
      day: "numeric",
      month: "short",
      year: "numeric",
      hour: "2-digit",
      minute: "2-digit"
    });
  }

  function addOccupiedSeat(nomorKursi) {
    if (!(occupiedList instanceof HTMLElement)) {
      return;
    }

    var key = String(nomorKursi);
    if (occupiedList.querySelector('[data-seat="' + key + '"]')) {
      return;
    }

    var item = makeElement("li", "seat", key);
    item.setAttribute("data-seat", key);
    occupiedList.appendChild(item);

    if (occupiedCount) {
      occupiedCount.textContent = String(occupiedList.children.length);
    }
  }

  function addReceiptRow(list, label, value) {
    var dt = makeElement("dt", null, label);
    var dd = makeElement("dd", null, value);
    list.appendChild(dt);
    list.appendChild(dd);
  }

  function clearTicket() {
    if (passengerName instanceof HTMLInputElement) {
      passengerName.value = "";
    }
    if (passengerPhone instanceof HTMLInputElement) {
      passengerPhone.value = "";
    }
    if (seatInput instanceof HTMLInputElement) {
      seatInput.value = "";
    }
    if (result) {
      clearChildren(result);
      result.hidden = true;
    }
    setError("");
    if (seatInput instanceof HTMLInputElement) {
      seatInput.focus();
    }
  }

  function renderConfirmation(ticket, passenger) {
    if (!result) {
      return;
    }

    clearChildren(result);

    var sheet = makeElement("article", "confirm-sheet");
    sheet.appendChild(makeElement("h2", null, "Tiket terbit"));
    sheet.appendChild(makeElement("p", "form-note", "Konfirmasi ini hanya tampilan di layar. Data penumpang tidak dikirim ke server."));
    sheet.appendChild(makeElement("p", "ticket-code", ticket.kode_tiket));

    var list = makeElement("dl", "receipt-list");
    addReceiptRow(list, "Rute", context.route);
    addReceiptRow(list, "Tanggal", context.date);
    addReceiptRow(list, "Jam berangkat", context.time);
    addReceiptRow(list, "Nomor kursi", ticket.nomor_kursi);
    addReceiptRow(list, "Tarif dibayar", formatRupiah(ticket.tarif_dibayar));
    addReceiptRow(list, "Diterbitkan oleh", context.issuedBy || "Tidak dicatat");
    addReceiptRow(list, "Waktu terbit", formatIssuedAt());
    addReceiptRow(list, "Nama penumpang", passenger.name || "Tidak dicantumkan");
    addReceiptRow(list, "Telepon penumpang", passenger.phone || "Tidak dicantumkan");
    sheet.appendChild(list);

    sheet.appendChild(makeElement("p", "ticket-note", "Tunjukkan tiket ini saat keberangkatan."));
    sheet.appendChild(makeElement("p", "ticket-note", "Data penumpang tidak disimpan."));

    var actions = makeElement("div", "confirm-actions");
    var nextButton = makeElement("button", "button button-secondary", "Terbitkan tiket lain");
    nextButton.type = "button";
    nextButton.addEventListener("click", clearTicket);

    actions.appendChild(nextButton);
    sheet.appendChild(actions);

    result.appendChild(sheet);
    result.hidden = false;
  }

  ticketForm.addEventListener("submit", function (event) {
    event.preventDefault();
    setError("");

    if (!ticketForm.reportValidity()) {
      return;
    }

    var csrfToken = csrfMeta ? csrfMeta.getAttribute("content") : "";
    if (!csrfToken) {
      setError("Token keamanan tidak tersedia. Muat ulang halaman.");
      return;
    }

    var departureId = Number.parseInt(departureInput ? departureInput.value : "", 10);
    var seatNumber = Number.parseInt(seatInput ? seatInput.value : "", 10);
    var tariff = tariffInput ? tariffInput.value : "";

    if (!Number.isInteger(departureId) || departureId < 1) {
      setError("Keberangkatan tidak valid. Muat ulang halaman.");
      return;
    }

    if (!Number.isInteger(seatNumber) || seatNumber < 1) {
      setError("Nomor kursi tidak valid.");
      return;
    }

    if (!/^\d{1,10}(\.\d{1,2})?$/.test(tariff)) {
      setError("Tarif tidak valid. Muat ulang halaman.");
      return;
    }

    var passenger = {
      name: passengerName instanceof HTMLInputElement ? passengerName.value.trim() : "",
      phone: passengerPhone instanceof HTMLInputElement ? passengerPhone.value.trim() : ""
    };

    setBusy(true);

    fetch("/tiket/terbitkan", {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        "Accept": "application/json",
        "X-CSRF-Token": csrfToken
      },
      body: JSON.stringify({
        keberangkatan_id: departureId,
        nomor_kursi: seatNumber,
        tarif_dibayar: tariff
      })
    })
      .then(function (response) {
        return response.json().catch(function () {
          return { ok: false, error: "Respons server tidak dapat dibaca." };
        }).then(function (data) {
          return { response: response, data: data };
        });
      })
      .then(function (outcome) {
        var data = outcome.data || {};

        if (!outcome.response.ok || data.ok !== true || !data.tiket) {
          setBusy(false);

          if (outcome.response.status === 409) {
            addOccupiedSeat(seatNumber);
            setError("Kursi sudah terjual. Pilih kursi lain.");
            if (seatInput instanceof HTMLInputElement) {
              seatInput.focus();
              seatInput.select();
            }
            return;
          }

          setError(typeof data.error === "string" && data.error !== ""
            ? data.error
            : "Tiket tidak dapat diterbitkan. Coba lagi.");
        } else {
          setBusy(false);
          renderConfirmation(data.tiket, passenger);
          addOccupiedSeat(seatNumber);
          if (seatInput instanceof HTMLInputElement) {
            seatInput.value = "";
          }
        }
      })
      .catch(function () {
        setBusy(false);
        setError("Tiket tidak dapat diterbitkan. Periksa koneksi lalu coba lagi.");
      });
  });
})();
