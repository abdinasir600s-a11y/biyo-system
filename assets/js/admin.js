/**
 * ============================================================================
 * BIYO SYSTEM - Admin JavaScript (assets/js/admin.js)
 * ============================================================================
 * 
 * Client-side logic-ka admin panel-ka. Dhamaan interactive features.
 * 
 * MODULES:
 * 1. Sidebar Menu: Accordion group toggle, auto-open active parent
 * 2. Mobile Sidebar: Open/close hamburger for responsive
 * 3. Theme Toggle: Dark/Light mode switch + cookie persistence
 * 4. Role-Driver Fields: Show/hide driver-specific form fields
 * 5. Source Owner Fields: Show/hide Baraakad-specific owner fields
 * 6. Order Type Toggle: Well vs Baraakad form visibility
 * 7. Tanker-Vehicle Link: Auto-populate vehicle dropdown from tanker map
 * 8. Order Review Auto-Total: Calculate water charge + delivery = total
 * 9. Tanker-Vehicle Sync: Capacity-based vehicle/tanker matching
 * 10. Payment Method Defaults: Auto-set company account from method
 * 11. Vehicle Availability Hint: Busy/Available status display
 * 12. Flow Form Draft: sessionStorage/localStorage form draft save/restore
 * 13. Purchase Payment: Methodâ†’Account wiring for purchase forms
 * 14. Purchase Amount Preview: qty Ã— unit = total, total âˆ’ paid = balance
 * 15. Payment Dynamic Form: Type-based field visibility (Customer/Supplier/Expense)
 * 16. Modal System: Open/close modals, static backdrop support
 * 17. Action Cards Dialog: Auto-convert detail/edit cards to modal overlays
 * 18. Delete Confirmation: Reusable delete dialog with URL redirect
 * 19. Toast Notifications: Server flash + client-side toast display
 * 20. Chart Rendering: Custom Canvas line/bar/doughnut charts
 * 21. Notification Bell: Dropdown notification panel toggle
 * ============================================================================
 */
document.addEventListener("DOMContentLoaded", () => {
  const ensureApiLoadingDialog = () => {
    let dialog = document.getElementById("apiLoadingDialog");
    if (dialog) return dialog;
    dialog = document.createElement("div");
    dialog.id = "apiLoadingDialog";
    dialog.className = "api-loading-backdrop";
    dialog.innerHTML = '<div class="api-loading-dialog"><div class="loader"></div><span>Processing EVC-Plus...</span></div>';
    document.body.appendChild(dialog);
    return dialog;
  };

  const formUsesMobileMoney = (form) => {
    if (!form) return false;
    return Array.from(form.querySelectorAll("select[name$='payment_method_id']")).some((select) => {
      const text = (select.selectedOptions[0]?.textContent || "").trim().toLowerCase();
      return text === "evc-plus";
    });
  };

  const showApiLoadingIfMobileMoney = (form) => {
    if (!formUsesMobileMoney(form) || !form.checkValidity()) return;
    ensureApiLoadingDialog().classList.add("show");
  };

  document.addEventListener("submit", (event) => {
    showApiLoadingIfMobileMoney(event.target);
  }, true);

  document.addEventListener("click", (event) => {
    const submitter = event.target.closest("button[type='submit'], input[type='submit']");
    const form = submitter ? submitter.closest("form") : null;
    if (!form) return;
    window.setTimeout(() => showApiLoadingIfMobileMoney(form), 0);
  }, true);

  /* â”€â”€ Block numbers on text-only inputs (With Premium Inline Error Msg) â”€â”€ */
  document.querySelectorAll(".text-only-input").forEach((input) => {
    let errorDiv = input.parentNode.querySelector('.text-only-error');
    if (!errorDiv) {
      errorDiv = document.createElement('div');
      errorDiv.className = 'text-only-error';
      errorDiv.style.color = '#e74c3c';
      errorDiv.style.fontSize = '12px';
      errorDiv.style.marginTop = '5px';
      errorDiv.style.display = 'none';
      errorDiv.style.fontWeight = '500';
      errorDiv.innerText = 'Numbers are not allowed in this field.';
      input.parentNode.appendChild(errorDiv);
    }

    let hideTimeout;
    const showError = () => {
      clearTimeout(hideTimeout);
      errorDiv.style.display = 'block';
      input.style.borderColor = '#e74c3c';
      hideTimeout = setTimeout(() => {
        errorDiv.style.display = 'none';
        input.style.borderColor = '';
      }, 2000);
    };

    input.addEventListener("keypress", (e) => {
      if (/[0-9]/.test(e.key)) {
        e.preventDefault();
        showError();
      }
    });
    input.addEventListener("input", () => {
      if (/[0-9]/.test(input.value)) {
        input.value = input.value.replace(/[0-9]/g, "");
        showError();
      }
    });
  });

  const groupToggles = document.querySelectorAll(".menu-group-toggle");
  groupToggles.forEach((toggle) => {
    toggle.addEventListener("click", () => {
      const group = toggle.nextElementSibling;
      document.querySelectorAll(".menu-group").forEach((item) => {
        if (item !== group) item.classList.remove("open");
      });
      groupToggles.forEach((btn) => {
        if (btn !== toggle) btn.classList.remove("open");
      });
      group.classList.toggle("open");
      toggle.classList.toggle("open");
    });
  });

  const active = document.querySelector(".menu-link.active");
  if (active) {
    const parent = active.closest(".menu-group");
    if (parent) {
      parent.classList.add("open");
      const button = parent.previousElementSibling;
      if (button && button.classList.contains("menu-group-toggle")) {
        button.classList.add("open");
      }
    }
  }

  const sidebar = document.getElementById("sidebar");
  const mobileOpen = document.getElementById("mobileOpen");
  const mobileClose = document.getElementById("mobileClose");
  if (mobileOpen) mobileOpen.addEventListener("click", () => sidebar.classList.add("show"));
  if (mobileClose) mobileClose.addEventListener("click", () => sidebar.classList.remove("show"));
  if (sidebar) {
    sidebar.querySelectorAll("a.menu-link").forEach((link) => {
      link.addEventListener("click", () => {
        if (window.innerWidth < 1024) sidebar.classList.remove("show");
      });
    });
    document.addEventListener("click", (event) => {
      if (window.innerWidth >= 1024 || !sidebar.classList.contains("show")) return;
      if (sidebar.contains(event.target) || mobileOpen?.contains(event.target)) return;
      sidebar.classList.remove("show");
    });
    window.addEventListener("resize", () => {
      if (window.innerWidth >= 1024) sidebar.classList.remove("show");
    });
  }

  const themeToggle = document.getElementById("themeToggleAdmin");
  if (themeToggle) {
    const renderThemeToggle = (isDark) => {
      themeToggle.setAttribute("aria-label", isDark ? "Switch to light mode" : "Switch to dark mode");
      themeToggle.setAttribute("title", isDark ? "Light" : "Dark");
      themeToggle.innerHTML = `
        <i class="fi ${isDark ? "fi-rr-sun" : "fi-rr-moon"}" aria-hidden="true"></i>
        <span class="theme-label">${isDark ? "Light" : "Dark"}</span>
      `;
    };
    themeToggle.addEventListener("click", () => {
      document.body.classList.toggle("dark-mode");
      const isDark = document.body.classList.contains("dark-mode");
      document.cookie = "theme=" + (isDark ? "dark" : "light") + "; path=/; max-age=" + (60 * 60 * 24 * 30);
      renderThemeToggle(isDark);
    });
  }

  const toggleRoleDriverFields = () => {
    document.querySelectorAll("select[name='role_name']").forEach((roleSelect) => {
      const form = roleSelect.closest("form");
      if (!form) return;
      const wrappers = form.querySelectorAll(".role-driver-fields");
      const apply = () => {
        const isDriver = roleSelect.value === "Driver";
        wrappers.forEach((w) => { w.style.display = isDriver ? "" : "none"; });
      };
      roleSelect.addEventListener("change", apply);
      apply();
    });
  };
  toggleRoleDriverFields();

  const toggleSalaryTypeFields = () => {
    document.querySelectorAll("select[name='salary_type']").forEach((select) => {
      const form = select.closest("form");
      if (!form) return;
      const basicSalaryInput = form.querySelector("[name='basic_salary']");
      if (!basicSalaryInput) return;
      const fieldContainer = basicSalaryInput.closest(".ui-field");
      if (!fieldContainer) return;

      const apply = () => {
        const isMonthly = select.value === "Monthly";
        const label = fieldContainer.querySelector("label");
        if (label) {
          label.textContent = isMonthly ? "Basic Salary" : "Per Delivery Commission";
        }
        basicSalaryInput.setAttribute('required', 'required');
      };

      select.addEventListener("change", apply);
      apply();
    });
  };
  toggleSalaryTypeFields();

  const toggleSourceOwnerFields = () => {
    document.querySelectorAll("select[name='source_type']").forEach((typeSelect) => {
      const form = typeSelect.closest("form");
      if (!form) return;
      const wrappers = form.querySelectorAll(".source-owner-wrap");
      const apply = () => {
        wrappers.forEach((w) => {
          w.style.display = typeSelect.value === "Baraakad" ? "" : "none";
        });
      };
      typeSelect.addEventListener("change", apply);
      apply();
    });
  };
  toggleSourceOwnerFields();

  const toggleOrderTypeFields = () => {
    document.querySelectorAll("select[name='order_type']").forEach((typeSelect) => {
      const form = typeSelect.closest("form");
      if (!form) return;
      const wellBlocks = form.querySelectorAll(".order-well-only");
      const baraakadBlocks = form.querySelectorAll(".order-baraakad-only");
      const isOptionalOrderField = (el) => {
        const name = String(el.name || "");
        return name === "landmark" || name.startsWith("landmark_") || name === "customer_note" || name.startsWith("customer_note_");
      };
      const apply = () => {
        const isWell = typeSelect.value === "Well";
        wellBlocks.forEach((b) => {
          b.style.display = isWell ? "" : "none";
          b.querySelectorAll("input, select").forEach((el) => {
            if (!isOptionalOrderField(el) && !el.readOnly) {
              if (isWell) el.setAttribute("required", "required");
              else el.removeAttribute("required");
            }
          });
        });
        baraakadBlocks.forEach((b) => {
          b.style.display = isWell ? "none" : "";
          b.querySelectorAll("input, select").forEach((el) => {
            if (!isOptionalOrderField(el) && !el.readOnly) {
              if (!isWell) el.setAttribute("required", "required");
              else el.removeAttribute("required");
            }
          });
        });
      };
      typeSelect.addEventListener("change", apply);
      apply();
    });
  };
  toggleOrderTypeFields();

  const setupOrderTankerVehicleLink = () => {
    const mapNode = document.getElementById("tankerVehicleMap");
    if (!mapNode) return;
    let tankerVehicleMap = {};
    try {
      tankerVehicleMap = JSON.parse(mapNode.textContent || "{}");
    } catch (_) {
      tankerVehicleMap = {};
    }

    document.querySelectorAll("select[name='requested_tanker_type_id']").forEach((tankerSelect) => {
      const form = tankerSelect.closest("form");
      if (!form) return;
      const vehicleDisplay = form.querySelector("#requested_vehicle_display");
      const apply = () => {
        if (!vehicleDisplay) return;
        const selected = tankerVehicleMap[tankerSelect.value] || {};
        vehicleDisplay.value = selected.vehicle_label || "";
      };
      tankerSelect.addEventListener("change", apply);
      apply();
    });
  };
  setupOrderTankerVehicleLink();

  const setupOrderReviewAutoTotal = () => {
    document.querySelectorAll(".flow-form").forEach((form) => {
      const requestedInput = form.querySelector(".js-review-requested-qty");
      const globalTankBalanceNode = form.querySelector(".js-global-tank-balance-val");
      const modeSelect = form.querySelector("select[name='fulfillment_mode']") || form.querySelector(".js-review-fulfillment-mode select");
      const fulfillFromBalanceWrap = form.querySelector(".js-fulfill-from-balance-wrap");
      const fulfillInput = form.querySelector("input[name='fulfill_from_stock_fuusto']");
      const purchaseQtyWrap = form.querySelector(".js-purchase-qty-wrap");
      const purchaseDisplay = form.querySelector(".js-review-purchase-qty-display");
      const sourceWrap = form.querySelector(".js-review-supplier-source-wrap");
      const sourceSelect = form.querySelector("select[name='selected_water_source_id']");
      const unitCostInput = form.querySelector(".js-review-purchase-unit-cost");
      const purchaseCostWrap = form.querySelector(".js-purchase-cost-wrap");
      const customerPriceInput = form.querySelector(".js-review-customer-unit-price");
      const deliveryInput = form.querySelector("input[name='delivery_charge_to_customer']");
      const totalInput = form.querySelector(".js-customer-total-amount-display");

      if (!deliveryInput || !totalInput) return;

      const globalOnHand = globalTankBalanceNode ? parseInt(String(globalTankBalanceNode.value || "0"), 10) || 0 : 0;
      const toNumber = (value) => {
        const parsed = parseFloat(String(value || "").replace(/,/g, ""));
        return Number.isFinite(parsed) ? parsed : 0;
      };
      const toInt = (value) => {
        const n = parseInt(String(value || "").replace(/,/g, ""), 10);
        return Number.isFinite(n) ? n : 0;
      };
      const round2 = (num) => Math.round(num * 100) / 100;

      const apply = () => {
        const requested = toInt(requestedInput?.value || 0);
        const onHand = globalOnHand;
        const mode = modeSelect ? String(modeSelect.value || "mixed") : "mixed";
        let fulfill = fulfillInput ? toInt(fulfillInput.value) : 0;
        const maxFulfill = Math.min(requested, onHand);

        if (mode === "purchase_only") {
          fulfill = 0;
          if (fulfillInput) { fulfillInput.value = "0"; fulfillInput.readOnly = true; }
        } else if (mode === "balance_only") {
          fulfill = Math.min(requested, maxFulfill);
          if (fulfillInput) { fulfillInput.value = String(fulfill); fulfillInput.readOnly = true; }
        } else {
          if (fulfillInput) fulfillInput.readOnly = false;
          if (fulfill > maxFulfill) {
            fulfill = maxFulfill;
            if (fulfillInput) fulfillInput.value = String(fulfill);
          }
        }
        if (fulfill < 0 && fulfillInput) { fulfill = 0; fulfillInput.value = "0"; }

        const purchaseQty = Math.max(0, requested - fulfill);
        if (purchaseDisplay) purchaseDisplay.value = String(purchaseQty);

        if (mode === "balance_only") {
          if (sourceWrap) sourceWrap.style.display = "none";
          if (purchaseQtyWrap) purchaseQtyWrap.style.display = "none";
          if (purchaseCostWrap) purchaseCostWrap.style.display = "none";
          if (fulfillFromBalanceWrap) fulfillFromBalanceWrap.style.display = "";
          if (sourceSelect) {
            sourceSelect.required = false;
            sourceSelect.value = "";
          }
          if (unitCostInput) {
            unitCostInput.required = false;
            unitCostInput.value = "";
            unitCostInput.removeAttribute("min");
          }
        } else if (mode === "purchase_only") {
          if (sourceWrap) sourceWrap.style.display = "";
          if (purchaseQtyWrap) purchaseQtyWrap.style.display = "";
          if (purchaseCostWrap) purchaseCostWrap.style.display = "";
          if (fulfillFromBalanceWrap) fulfillFromBalanceWrap.style.display = "none";
          if (sourceSelect) sourceSelect.required = true;
          if (unitCostInput) {
            unitCostInput.required = true;
            unitCostInput.setAttribute("min", "0.001");
          }
        } else {
          if (sourceWrap) sourceWrap.style.display = "";
          if (purchaseQtyWrap) purchaseQtyWrap.style.display = "";
          if (purchaseCostWrap) purchaseCostWrap.style.display = "";
          if (fulfillFromBalanceWrap) fulfillFromBalanceWrap.style.display = "";
          if (sourceSelect) sourceSelect.required = true;
          if (unitCostInput) {
            unitCostInput.required = true;
            unitCostInput.setAttribute("min", "0.001");
          }
        }

        const sellPrice = customerPriceInput ? toNumber(customerPriceInput.value) : 0;
        const delivery = toNumber(deliveryInput.value);
        const waterAmount = requested * sellPrice;
        const total = round2(waterAmount + delivery);
        totalInput.value = total.toFixed(2);
      };

      [requestedInput, fulfillInput, unitCostInput, customerPriceInput, deliveryInput, modeSelect].forEach((input) => {
        if (!input) return;
        input.addEventListener("input", apply);
        input.addEventListener("change", apply);
      });
      apply();
    });
  };
  setupOrderReviewAutoTotal();

  /* â”€â”€ Real-time number-field validation for fulfillment forms â”€â”€ */
  const setupFlowFormNumberValidation = () => {
    const forms = document.querySelectorAll(".flow-form, .ui-form");
    forms.forEach((form) => {
      const numberInputs = form.querySelectorAll('input[type="number"]');
      numberInputs.forEach((input) => {
        if (input.readOnly || input.type === "hidden") return;
        const validate = () => {
          const val = parseFloat(input.value);
          const minAttr = input.getAttribute("min");
          const minVal = minAttr !== null ? parseFloat(minAttr) : null;
          if (input.value !== "" && minVal !== null && !isNaN(minVal) && minVal > 0) {
            if (isNaN(val) || val < minVal) {
              input.setCustomValidity("Value must be at least " + minVal + ". Zero and negative values are not allowed.");
            } else {
              input.setCustomValidity("");
            }
          } else {
            input.setCustomValidity("");
          }
        };
        input.addEventListener("input", validate);
        input.addEventListener("change", validate);
        validate();
      });
    });
  };
  setupFlowFormNumberValidation();

  const setupStrictBusinessNumberInputs = () => {
    const quantitySelector = [
      ".js-whole-quantity",
      ".js-whole-quantity-zero",
      "input[name='requested_quantity_fuusto']",
      "input[name='fulfill_from_stock_fuusto']",
      "input[name='quantity_fuusto']"
    ].join(",");
    const moneySelector = [
      ".js-money-positive",
      ".js-money-zero",
      "input[name='purchase_unit_cost']",
      "input[name='customer_unit_price']",
      "input[name='delivery_charge_to_customer']",
      "input[name='unit_cost']",
      "input[name='paid_amount']",
      "input[name='purchase_additional_payment']"
    ].join(",");

    document.querySelectorAll(quantitySelector).forEach((input) => {
      input.setAttribute("inputmode", "numeric");
      input.title = "Enter a whole number of 1 or greater. Do not start with zero.";
      input.addEventListener("keydown", (event) => {
        if (["e", "E", "+", "-", ".", ","].includes(event.key)) event.preventDefault();
      });
      input.addEventListener("input", () => {
        const clean = String(input.value || "").replace(/[^0-9]/g, "");
        if (input.value !== clean) input.value = clean;
        const zeroAllowed = input.classList.contains("js-whole-quantity-zero") ||
          input.name === "fulfill_from_stock_fuusto";
        const validPattern = zeroAllowed ? /^(?:0|[1-9][0-9]*)$/ : /^[1-9][0-9]*$/;
        if (clean !== "" && !validPattern.test(clean)) {
          input.setCustomValidity(zeroAllowed
            ? "Enter a whole number of zero or greater. Do not use leading zeros."
            : "Enter a whole number of 1 or greater. Do not start with zero.");
        } else {
          input.setCustomValidity("");
        }
      });
      input.addEventListener("invalid", () => {
        if (!input.validity.customError) {
          input.setCustomValidity("Enter a whole number of 1 or greater. Do not start with zero.");
        }
      });
      input.dispatchEvent(new Event("input", { bubbles: true }));
    });

    document.querySelectorAll(moneySelector).forEach((input) => {
      input.setAttribute("inputmode", "decimal");
      if (input.type === "number") input.step = "any";
      if (input.name === "purchase_unit_cost") {
        const label = input.closest(".ui-field")?.querySelector("label");
        if (label) label.textContent = "Supplier Cost (Buying) per fuusto";
        input.placeholder = "Supplier cost per fuusto, e.g. 2.50";
        input.title = "Enter the supplier buying cost for one fuusto.";
      }
      input.addEventListener("keydown", (event) => {
        if (["e", "E", "+", "-", ","].includes(event.key)) event.preventDefault();
      });
      input.addEventListener("input", () => {
        let clean = String(input.value || "").replace(/[^0-9.]/g, "");
        const dot = clean.indexOf(".");
        if (dot >= 0) clean = clean.slice(0, dot + 1) + clean.slice(dot + 1).replace(/\./g, "");
        if (input.value !== clean) input.value = clean;
        const zeroAllowed = input.classList.contains("js-money-zero") ||
          input.name === "paid_amount" || input.name === "purchase_additional_payment";
        const value = Number(clean);
        if (clean !== "" && (!Number.isFinite(value) || value < 0 || (!zeroAllowed && value <= 0))) {
          input.setCustomValidity(zeroAllowed
            ? "Amount must be zero or greater."
            : "Amount must be greater than zero.");
        } else {
          input.setCustomValidity("");
        }
      });
      input.dispatchEvent(new Event("input", { bubbles: true }));
    });
  };
  setupStrictBusinessNumberInputs();

  const setupOrderReviewTankerVehicleSync = () => {
    document.querySelectorAll(".flow-form").forEach((form) => {
      const requestedInput = form.querySelector(".js-review-requested-qty");
      const tankerTypeInput = form.querySelector(".js-review-tanker-type-display");
      const vehicleDisplayInput = form.querySelector(".js-review-vehicle-display");
      const vehicleSelect = form.querySelector(".js-review-vehicle-select");
      const tankerMetaNode = form.querySelector(".js-review-tanker-meta");
      const vehicleMetaNode = form.querySelector(".js-review-vehicle-meta");
      const driverOptionsNode = form.querySelector(".js-review-driver-options");
      const driverDisplayInput = form.querySelector(".js-review-driver-display");
      const driverIdInput = form.querySelector(".js-review-driver-input");

      if (!requestedInput || !vehicleSelect || !tankerMetaNode || !vehicleMetaNode) return;

      let tankerMetaByCapacity = {};
      let vehicleMetaByCapacity = {};
      let driverOptions = {};
      try { tankerMetaByCapacity = JSON.parse(tankerMetaNode.value || "{}"); } catch (_) {}
      try { vehicleMetaByCapacity = JSON.parse(vehicleMetaNode.value || "{}"); } catch (_) {}
      try { driverOptions = JSON.parse(driverOptionsNode?.value || "{}"); } catch (_) {}

      const toInt = (value) => {
        const n = parseInt(String(value || "").replace(/,/g, ""), 10);
        return Number.isFinite(n) ? n : 0;
      };

      const syncDriver = () => {
        if (!driverIdInput || !driverDisplayInput) return;
        const driverId = String(driverIdInput.value || "");
        driverDisplayInput.value = driverId ? (driverOptions[String(driverId)] || "Assigned Driver") : "Select driver";
      };

      const pickVehicleValue = (vehicles, previousValue) => {
        if (previousValue && vehicles.some((v) => String(v.value) === String(previousValue))) return String(previousValue);
        const firstAvailable = vehicles.find((v) => !v.busy_order_id && String(v.status || "Active") === "Active");
        return firstAvailable ? String(firstAvailable.value) : (vehicles.length ? String(vehicles[0].value) : "");
      };

      const apply = () => {
        const requested = toInt(requestedInput.value);
        let tankerMeta = null;
        let vehicles = [];
        let selectedCapacity = null;
        const sortedCapacities = Object.keys(tankerMetaByCapacity).map(Number).sort((a, b) => a - b);
        
        if (sortedCapacities.length > 0) {
          for (const cap of sortedCapacities) {
            if (cap >= requested) {
              if (!tankerMeta) tankerMeta = tankerMetaByCapacity[String(cap)];
              const groupVehicles = Array.isArray(vehicleMetaByCapacity[String(cap)]) ? vehicleMetaByCapacity[String(cap)] : [];
              const available = groupVehicles.filter((v) => !v.busy_order_id && String(v.status || "Active") === "Active");
              if (available.length) {
                selectedCapacity = cap;
                vehicles = groupVehicles;
                break;
              }
            }
          }
        } else {
          // If no capacities (e.g. only Baraakad context), try to get all from vehicleMetaByCapacity
          Object.values(vehicleMetaByCapacity).forEach(vGroup => {
            vehicles = vehicles.concat(vGroup);
          });
        }

        if (tankerTypeInput) tankerTypeInput.value = tankerMeta ? String(tankerMeta.tanker_name || "") : (sortedCapacities.length > 0 ? `No tanker type for ${requested} fuusto` : "N/A");
        const requestedKey = String(requested || 0);
        const previousValue = vehicleSelect.dataset.lastRequestedQty === requestedKey ? vehicleSelect.value : "";
        vehicleSelect.innerHTML = '<option value="">Select vehicle</option>';
        vehicles.forEach((v) => {
          const opt = document.createElement("option");
          opt.value = String(v.value);
          opt.textContent = String(v.label || "");
          if (v.busy_order_id || String(v.status || "Active") !== "Active") opt.disabled = true;
          vehicleSelect.appendChild(opt);
        });
        vehicleSelect.value = pickVehicleValue(vehicles, previousValue);
        vehicleSelect.dataset.lastRequestedQty = requestedKey;
        
        if (vehicleDisplayInput) {
          const txt = vehicleSelect.options[vehicleSelect.selectedIndex]?.text || "No matched vehicle";
          vehicleDisplayInput.value = txt.replace(/\s*\[[^\]]+\]\s*$/, "");
        }
        const enabledOptions = Array.from(vehicleSelect.options).filter((opt) => opt.value && !opt.disabled);
        const shouldShowSelect = enabledOptions.length > 1;
        vehicleSelect.style.display = shouldShowSelect ? "" : "none";
        if (vehicleDisplayInput) vehicleDisplayInput.style.display = shouldShowSelect ? "none" : "";
        syncDriver();
        vehicleSelect.dispatchEvent(new Event("change", { bubbles: true }));
      };

      requestedInput.addEventListener("input", apply);
      requestedInput.addEventListener("change", apply);
      vehicleSelect.addEventListener("change", () => {
        if (vehicleDisplayInput) {
          const txt = vehicleSelect.options[vehicleSelect.selectedIndex]?.text || "No matched vehicle";
          vehicleDisplayInput.value = txt.replace(/\s*\[[^\]]+\]\s*$/, "");
        }
      });
      if (driverIdInput) {
        driverIdInput.addEventListener("change", syncDriver);
      }
      apply();
    });
  };
  setupOrderReviewTankerVehicleSync();

  const setupOrderPaymentDefaults = () => {
    const defaultsNode = document.getElementById("orderPaymentMethodDefaults");
    const accountNamesNode = document.getElementById("orderPaymentAccountNames");
    if (!defaultsNode) return;
    let defaults = {};
    let accountNames = {};
    try {
      defaults = JSON.parse(defaultsNode.value || "{}");
    } catch (_) {
      defaults = {};
    }
    try {
      accountNames = JSON.parse(accountNamesNode?.value || "{}");
    } catch (_) {
      accountNames = {};
    }

    [
      ["supplier_payment_method_id", "supplier_company_account_id", "supplier_company_account_display"],
      ["customer_payment_method_id", "customer_company_account_id", "customer_company_account_display"],
    ].forEach(([methodName, hiddenAccountId, displayId]) => {
      const methodSelect = document.querySelector(`select[name='${methodName}']`);
      const accountHidden = document.getElementById(hiddenAccountId);
      const accountDisplay = document.getElementById(displayId);
      if (!methodSelect || !accountHidden || !accountDisplay) return;
      const apply = () => {
        const accountId = String(defaults[methodSelect.value] || "");
        accountHidden.value = accountId;
        accountDisplay.value = accountNames[accountId] || "";
      };
      methodSelect.addEventListener("change", apply);
      apply();
    });
  };
  setupOrderPaymentDefaults();

  const setupPayablePaymentDefaults = () => {
    const defaultsNode = document.getElementById("payablePaymentMethodDefaults");
    const remainingNode = document.getElementById("payableRemainingAmounts");
    if (!defaultsNode) return;

    let defaults = {};
    let remainingAmounts = {};
    try {
      defaults = JSON.parse(defaultsNode.value || "{}");
    } catch (_) {
      defaults = {};
    }
    try {
      remainingAmounts = JSON.parse(remainingNode?.value || "{}");
    } catch (_) {
      remainingAmounts = {};
    }

    const modal = document.getElementById("payableModal");
    if (!modal) return;
    const form = modal.querySelector("form");
    if (!form) return;

    const payableSelect = form.querySelector("select[name='supplier_payable_id']");
    const methodSelect = form.querySelector("select[name='payment_method_id']");
    const accountSelect = form.querySelector("select[name='company_account_id']");
    const amountInput = form.querySelector("input[name='amount']");
    if (!methodSelect || !accountSelect) return;

    const applyPaymentMethod = () => {
      const methodId = String(methodSelect.value || "");
      const accountId = String(defaults[methodId] || "");
      accountSelect.value = accountId;

      // Keep consistent with other payment panels: prevent manual open when default mapping exists.
      accountSelect.style.pointerEvents = accountId ? "none" : "";
      accountSelect.tabIndex = accountId ? -1 : 0;
      accountSelect.classList.toggle("ui-input-disabled", !!accountId);
    };

    const validatePayableAmount = () => {
      if (!payableSelect || !amountInput) return true;
      const payableId = String(payableSelect.value || "");
      const maxAmount = Number.parseFloat(remainingAmounts[payableId] || "0");
      const amount = Number.parseFloat(amountInput.value || "0");

      amountInput.setCustomValidity("");
      if (!payableId) {
        amountInput.setCustomValidity("Select a payable first.");
      } else if (!Number.isFinite(amount) || amount <= 0) {
        amountInput.setCustomValidity("Amount must be greater than 0.");
      } else if (Number.isFinite(maxAmount) && maxAmount > 0 && amount > maxAmount) {
        amountInput.setCustomValidity(`Amount cannot exceed the remaining payable amount (${maxAmount.toFixed(2)}).`);
      }
      return amountInput.checkValidity();
    };

    const applyPayableAmount = () => {
      if (!payableSelect || !amountInput) return;
      const payableId = String(payableSelect.value || "");
      const maxAmount = Number.parseFloat(remainingAmounts[payableId] || "0");

      amountInput.min = "0.01";
      amountInput.step = "0.01";
      if (payableId && Number.isFinite(maxAmount) && maxAmount > 0) {
        amountInput.value = maxAmount.toFixed(2);
        amountInput.max = maxAmount.toFixed(2);
        amountInput.disabled = false;
      } else {
        amountInput.value = "";
        amountInput.removeAttribute("max");
        amountInput.disabled = true;
      }
      validatePayableAmount();
    };

    methodSelect.addEventListener("change", applyPaymentMethod);
    payableSelect?.addEventListener("change", applyPayableAmount);
    amountInput?.addEventListener("input", validatePayableAmount);
    form.addEventListener("submit", (event) => {
      if (!validatePayableAmount()) {
        event.preventDefault();
        amountInput?.reportValidity();
      }
    });

    applyPaymentMethod();
    applyPayableAmount();
  };
  setupPayablePaymentDefaults();

  const setupVehicleAvailabilityHint = () => {
    const vehicleSelect = document.getElementById("vehicle_id");
    const hint = document.getElementById("vehicle_availability_hint");
    if (!vehicleSelect || !hint) return;
    const apply = () => {
      const selectedText = vehicleSelect.options[vehicleSelect.selectedIndex]?.text || "";
      if (selectedText.includes("[Busy:")) {
        hint.textContent = "This vehicle is busy on another active order. Choose an available one.";
        hint.style.color = "#b45309";
      } else if (selectedText.includes("[Available]")) {
        hint.textContent = "Vehicle is available.";
        hint.style.color = "";
      } else {
        hint.textContent = "";
      }
    };
    vehicleSelect.addEventListener("change", apply);
    apply();
  };
  setupVehicleAvailabilityHint();

  const setupFlowFormDraftPersistence = () => {
    const flowForm = document.querySelector(".flow-form");
    if (!flowForm) return;
    const params = new URLSearchParams(window.location.search || "");
    const orderId = String(params.get("order_id") || "").trim();
    const step = String(params.get("step") || "").trim();
    if (!orderId || !step) return;

    const storageKey = `orderFlowDraft:${orderId}:step:${step}`;
    const fields = Array.from(
      flowForm.querySelectorAll("input[name], select[name], textarea[name]")
    );
    const shouldSkipDraftField = (field) => (
      field?.dataset?.noPhoneAutofill === "1" ||
      field?.name === "supplier_payer_phone"
    );

    const readDraft = () => {
      try {
        const raw = sessionStorage.getItem(storageKey) || localStorage.getItem(storageKey);
        return raw ? JSON.parse(raw) : {};
      } catch (_) {
        return {};
      }
    };

    const writeDraft = () => {
      const draft = {};
      fields.forEach((field) => {
        if (!field.name || field.disabled) return;
        if (shouldSkipDraftField(field)) return;
        if (field.type === "password" || field.type === "file") return;
        if ((field.type === "checkbox" || field.type === "radio") && !field.checked) {
          return;
        }
        draft[field.name] = field.value;
      });
      try {
        sessionStorage.setItem(storageKey, JSON.stringify(draft));
      } catch (_) {}
      try {
        localStorage.setItem(storageKey, JSON.stringify(draft));
      } catch (_) {}
    };

    const restoreDraft = () => {
      const draft = readDraft();
      if (!draft || typeof draft !== "object") return;
      fields.forEach((field) => {
        if (!field.name || !(field.name in draft)) return;
        if (shouldSkipDraftField(field)) {
          field.value = "";
          return;
        }
        if (field.type === "checkbox" || field.type === "radio") {
          field.checked = String(field.value) === String(draft[field.name]);
        } else {
          field.value = draft[field.name];
        }
      });
      fields.forEach((field) => {
        field.dispatchEvent(new Event("input", { bubbles: true }));
        field.dispatchEvent(new Event("change", { bubbles: true }));
      });
      return draft;
    };

    const restoredDraft = restoreDraft();
    // Second pass helps when other scripts rebuild dropdowns (like vehicle list) after first restore.
    if (restoredDraft && typeof restoredDraft === "object") {
      window.setTimeout(() => {
        fields.forEach((field) => {
          if (!field.name || !(field.name in restoredDraft)) return;
          if (shouldSkipDraftField(field)) {
            field.value = "";
            return;
          }
          if (field.type === "checkbox" || field.type === "radio") {
            field.checked = String(field.value) === String(restoredDraft[field.name]);
          } else {
            field.value = restoredDraft[field.name];
          }
          field.dispatchEvent(new Event("input", { bubbles: true }));
          field.dispatchEvent(new Event("change", { bubbles: true }));
        });
      }, 0);
    }
    fields.forEach((field) => {
      field.addEventListener("input", writeDraft);
      field.addEventListener("change", writeDraft);
    });
    fields.forEach((field) => {
      if (shouldSkipDraftField(field)) field.value = "";
    });
    flowForm.querySelectorAll(".flow-nav a[href]").forEach((link) => {
      link.addEventListener("click", writeDraft);
    });
    flowForm.addEventListener("submit", () => {
      try {
        sessionStorage.removeItem(storageKey);
      } catch (_) {}
      try {
        localStorage.removeItem(storageKey);
      } catch (_) {}
    });
  };
  setupFlowFormDraftPersistence();

  const wirePurchasePaymentFields = (defaultsId, namesId, formRoot) => {
    const defaultsNode = document.getElementById(defaultsId);
    const namesNode = document.getElementById(namesId);
    if (!defaultsNode || !formRoot) return;
    let defaults = {};
    let accountNames = {};
    try {
      defaults = JSON.parse(defaultsNode.value || "{}");
    } catch (_) {
      defaults = {};
    }
    try {
      accountNames = JSON.parse(namesNode?.value || "{}");
    } catch (_) {
      accountNames = {};
    }
    const methodSelect = formRoot.querySelector("select[name='purchase_payment_method_id']");
    const accountHidden = formRoot.querySelector("input[name='purchase_company_account_id']");
    const accountDisplay = formRoot.querySelector("[id^='purchase_company_account_display']");
    if (!methodSelect || !accountHidden || !accountDisplay) return;
    const apply = () => {
      const accountId = String(defaults[methodSelect.value] || "");
      accountHidden.value = accountId;
      accountDisplay.value = accountNames[accountId] || "";
    };
    methodSelect.addEventListener("change", apply);
    apply();
  };

  const setupPurchasePaymentSection = () => {
    const modalForm = document.querySelector("#purchaseModal form");
    if (modalForm) {
      wirePurchasePaymentFields("purchasePaymentMethodDefaultsModal", "purchasePaymentAccountNamesModal", modalForm);
    }
    const editForm = document.getElementById("editPurchaseForm");
    if (editForm) {
      wirePurchasePaymentFields("purchasePaymentMethodDefaults", "purchasePaymentAccountNames", editForm);
    }
  };
  setupPurchasePaymentSection();

  const setupPurchaseAmountPreview = () => {
    const modalForm = document.querySelector("#purchaseModal form");
    if (!modalForm) return;
    const qtyInput = modalForm.querySelector("input[name='quantity_fuusto']");
    const unitInput = modalForm.querySelector("input[name='unit_cost']");
    const paidInput = modalForm.querySelector("input[name='paid_amount']");
    const totalEl = document.getElementById("purchase_total_preview");
    const balanceEl = document.getElementById("purchase_balance_preview");
    if (!qtyInput || !unitInput || !paidInput || !totalEl || !balanceEl) return;
    const num = (v) => {
      const n = parseFloat(String(v || "").replace(/,/g, ""));
      return Number.isFinite(n) ? n : 0;
    };
    const round2 = (x) => Math.round(x * 100) / 100;
    let paidWasEdited = false;
    const paidField = paidInput.closest(".ui-field");
    const validationPopup = document.createElement("div");
    validationPopup.className = "number-validation-popup";
    validationPopup.hidden = true;
    validationPopup.innerHTML = '<span class="number-validation-icon">!</span><span class="number-validation-message"></span>';
    paidField?.appendChild(validationPopup);

    const showPaidError = (message) => {
      paidInput.setCustomValidity(message);
      paidInput.setAttribute("aria-invalid", message !== "" ? "true" : "false");
      const messageNode = validationPopup.querySelector(".number-validation-message");
      if (messageNode) messageNode.textContent = message;
      validationPopup.hidden = message === "";
    };
    const apply = () => {
      const total = round2(num(qtyInput.value) * num(unitInput.value));
      if (!paidWasEdited) {
        paidInput.value = total.toFixed(2);
      }
      const paid = Math.max(0, num(paidInput.value));
      totalEl.value = total.toFixed(2);
      balanceEl.value = round2(Math.max(0, total - paid)).toFixed(2);
      if (paid > total) {
        showPaidError("Amount Paying Now cannot exceed Total Cost: " + total.toFixed(2) + ".");
      } else {
        showPaidError("");
      }
    };
    [qtyInput, unitInput].forEach((el) => {
      el.addEventListener("input", apply);
      el.addEventListener("change", apply);
    });
    paidInput.addEventListener("input", () => {
      paidWasEdited = true;
      apply();
      const total = round2(num(qtyInput.value) * num(unitInput.value));
      if (num(paidInput.value) > total) {
        paidInput.reportValidity();
      }
    });
    paidInput.addEventListener("change", () => {
      apply();
      const total = round2(num(qtyInput.value) * num(unitInput.value));
      if (num(paidInput.value) > total) {
        paidInput.reportValidity();
      }
    });
    modalForm.addEventListener("submit", (event) => {
      apply();
      const total = round2(num(qtyInput.value) * num(unitInput.value));
      if (num(paidInput.value) > total) {
        event.preventDefault();
        event.stopPropagation();
        paidInput.focus();
        paidInput.reportValidity();
      }
    });
    apply();
  };
  setupPurchaseAmountPreview();

  const setupEditPurchaseReconciliationPreview = () => {
    const form = document.getElementById("editPurchaseForm");
    if (!form) return;
    const qty = form.querySelector("input[name='quantity_fuusto']");
    const unit = form.querySelector("input[name='unit_cost']");
    const payNow = form.querySelector("input[name='purchase_additional_payment']");
    const total = document.getElementById("purchase_edit_total_preview");
    const paidDb = document.getElementById("purchase_edit_paid_db");
    const balance = document.getElementById("purchase_edit_balance_preview");
    if (!qty || !unit || !payNow || !total || !paidDb || !balance) return;
    const oldPaid = Number(String(paidDb.value || "0").replace(/,/g, "")) || 0;
    let lastSuggested = null;
    const apply = () => {
      const newTotal = Math.round(((Number(qty.value) || 0) * (Number(unit.value) || 0)) * 100) / 100;
      const due = Math.max(0, Math.round((newTotal - oldPaid) * 100) / 100);
      const refund = Math.max(0, Math.round((oldPaid - newTotal) * 100) / 100);
      total.value = newTotal.toFixed(2);
      balance.value = refund > 0
        ? "Refund to original account: " + refund.toFixed(2)
        : due.toFixed(2);
      const current = Number(payNow.value || 0);
      if (lastSuggested === null || current === lastSuggested) {
        payNow.value = due.toFixed(2);
        lastSuggested = due;
      }
      if ((Number(payNow.value) || 0) > due) {
        payNow.setCustomValidity("Amount Paying Now cannot exceed the new balance due: " + due.toFixed(2) + ".");
      } else {
        payNow.setCustomValidity("");
      }
    };
    [qty, unit, payNow].forEach((input) => {
      input.addEventListener("input", apply);
      input.addEventListener("change", apply);
    });
    form.addEventListener("submit", (event) => {
      apply();
      if (!form.checkValidity()) {
        event.preventDefault();
        form.reportValidity();
      }
    });
    apply();
  };
  setupEditPurchaseReconciliationPreview();

  const setupCompletePurchaseFormValidation = () => {
    const purchaseForms = [
      document.querySelector("#purchaseModal form"),
      document.getElementById("editPurchaseForm")
    ].filter(Boolean);

    purchaseForms.forEach((form) => {
      const source = form.querySelector("select[name='water_source_id']");
      const qty = form.querySelector("input[name='quantity_fuusto']");
      const unit = form.querySelector("input[name='unit_cost']");
      const amount = form.querySelector(
        "input[name='paid_amount'], input[name='purchase_additional_payment']"
      );
      const method = form.querySelector("select[name='purchase_payment_method_id']");
      const methodWrap = form.querySelector(".js-purchase-payment-method-wrap");
      const totalPreview = form.querySelector("#purchase_total_preview, #purchase_edit_total_preview");
      const paidDb = form.querySelector("#purchase_edit_paid_db");

      const moneyPattern = /^(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/;
      const quantityPattern = /^[1-9][0-9]*$/;
      const number = (value) => {
        const parsed = Number.parseFloat(String(value || "").trim());
        return Number.isFinite(parsed) ? parsed : 0;
      };

      const validate = () => {
        if (source) {
          source.setCustomValidity(source.value ? "" : "Please select a Water Source.");
        }
        if (qty) {
          const rawQty = String(qty.value || "").trim();
          qty.setCustomValidity(
            quantityPattern.test(rawQty)
              ? ""
              : "Enter a whole Quantity of 1 or greater. Do not start with zero."
          );
        }
        if (unit) {
          const rawUnit = String(unit.value || "").trim();
          unit.setCustomValidity(
            moneyPattern.test(rawUnit) && number(rawUnit) > 0
              ? ""
              : "Unit Cost must be greater than zero. Decimals are allowed."
          );
        }
        if (amount) {
          const rawAmount = String(amount.value || "").trim();
          const amountValue = number(rawAmount);
          const hasPayment = amountValue > 0;
          if (methodWrap) {
            methodWrap.style.display = hasPayment ? "" : "none";
          }
          if (method && !hasPayment && method.value) {
            method.value = "";
            method.dispatchEvent(new Event("change", { bubbles: true }));
          }
          const totalValue = number(totalPreview?.value);
          const oldPaid = number(paidDb?.value);
          const maximum = form.id === "editPurchaseForm"
            ? Math.max(0, totalValue - oldPaid)
            : totalValue;
          let amountError = "";
          if (!moneyPattern.test(rawAmount) || amountValue < 0) {
            amountError = "Amount Paying must be zero or greater. Decimals are allowed.";
          } else if (amountValue > maximum + 0.000001) {
            amountError = "Amount Paying cannot exceed " +
              (form.id === "editPurchaseForm" ? "the new Balance Due: " : "Total Cost: ") +
              maximum.toFixed(2) + ".";
          }
          amount.setCustomValidity(amountError);
          if (method) {
            method.setCustomValidity(
              amountValue > 0 && !method.value
                ? "Please select a Payment Method when paying an amount."
                : ""
            );
          }
        }
        return form.checkValidity();
      };

      [source, qty, unit, amount, method].forEach((field) => {
        if (!field) return;
        field.addEventListener("input", validate);
        field.addEventListener("change", validate);
      });

      form.addEventListener("submit", (event) => {
        if (validate()) return;
        event.preventDefault();
        event.stopPropagation();
        const firstInvalid = form.querySelector(":invalid");
        firstInvalid?.focus();
        firstInvalid?.reportValidity();
      });

      validate();
    });
  };
  setupCompletePurchaseFormValidation();

  const setupPaymentDynamicForm = () => {
    const form = document.querySelector("#paymentModal form");
    if (!form) return;
    const typeSelect = form.querySelector("select[name='reference_type']");
    const refSelect = form.querySelector("select[name='reference_id']");
    const refWrap = refSelect?.closest(".ui-field");
    const refLabel = refWrap?.querySelector("label");
    const customerWrap = form.querySelector(".payment-customer-wrap");
    const customerSelect = form.querySelector("select[name='payment_customer_id']");
    const payableWrap = form.querySelector(".payment-payable-wrap");
    const expenseWrap = form.querySelector(".payment-expense-wrap");
    const salaryWrap = form.querySelector(".payment-salary-wrap");
    const payableRef = form.querySelector("select[name='payable_reference_id']");
    const expenseRef = form.querySelector("select[name='expense_reference_id']");
    const direction = form.querySelector("input[name='direction'], select[name='direction']");
    const method = form.querySelector("select[name='payment_method_id']");
    const account = form.querySelector("[name='company_account_id']");
    const amountInput = form.querySelector("input[name='amount']");
    const phoneInput = form.querySelector("[data-evc-plus-phone='1']");

    const defaults = {};
    const defaultsInput = form.querySelector("#methodDefaultsData");
    let referenceMeta = {};
    const referenceMetaInput = form.querySelector("#paymentReferenceMeta");
    if (defaultsInput && defaultsInput.value) {
      try {
        const parsed = JSON.parse(defaultsInput.value);
        Object.keys(parsed).forEach((k) => { defaults[k] = String(parsed[k]); });
      } catch (_) {}
    }
    if (referenceMetaInput && referenceMetaInput.value) {
      try { referenceMeta = JSON.parse(referenceMetaInput.value); } catch (_) { referenceMeta = {}; }
    }
    if (method && account) {
      method.addEventListener("change", () => {
        if (!defaults[method.value]) return;
        account.value = defaults[method.value];
      });
    }

    const setVisible = (wrap, visible) => {
      if (!wrap) return;
      wrap.style.display = visible ? "" : "none";
      wrap.querySelectorAll("select, input, textarea").forEach((field) => {
        if (field.type === "hidden") return;
        field.required = visible && field.dataset.optional !== "1";
      });
    };

    const selectedMeta = (type, id) => (referenceMeta[type] && referenceMeta[type][String(id || "")]) || {};
    const setAmountAndPhone = (type, id, forceAmount = true) => {
      const meta = selectedMeta(type, id);
      if (amountInput && forceAmount) {
        amountInput.value = meta.amount && Number(meta.amount) > 0 ? meta.amount : "";
      }
      if (phoneInput) {
        if (["SupplierPayable", "DriverExpense", "EmployeeSalary"].includes(type)) {
          phoneInput.value = "";
          phoneInput.placeholder = "Enter phone no";
          phoneInput.setAttribute("autocomplete", "off");
        } else {
          phoneInput.value = meta.phone || phoneInput.dataset.defaultPhone || "";
          phoneInput.placeholder = "Customer mobile number";
        }
      }
    };

    const syncOrderOptionsForCustomer = () => {
      if (!refSelect) return;
      const selectedCustomer = customerSelect?.value || "";
      let firstVisible = "";
      Array.from(refSelect.options).forEach((option) => {
        if (!option.value) {
          option.hidden = false;
          return;
        }
        const meta = selectedMeta("CustomerOrder", option.value);
        const visible = Boolean(selectedCustomer) && String(meta.customer_id || "") === String(selectedCustomer);
        option.hidden = !visible;
        if (visible && !firstVisible) firstVisible = option.value;
      });
      if (refSelect.value && refSelect.selectedOptions[0]?.hidden) {
        refSelect.value = "";
      }
      if (!refSelect.value && firstVisible) {
        refSelect.value = firstVisible;
      }
    };

    const applyType = (forceAmount = true) => {
      if (!typeSelect || !refSelect) return;
      setVisible(customerWrap, false);
      setVisible(refWrap, false);
      setVisible(payableWrap, false);
      setVisible(expenseWrap, false);
      setVisible(salaryWrap, false);
      payableWrap && (payableWrap.style.display = "none");
      expenseWrap && (expenseWrap.style.display = "none");
      salaryWrap && (salaryWrap.style.display = "none");

      if (typeSelect.value === "CustomerOrder") {
        direction.value = "IN";
        setVisible(customerWrap, true);
        setVisible(refWrap, true);
        if (refLabel) refLabel.textContent = "Customer Order";
        syncOrderOptionsForCustomer();
        setAmountAndPhone("CustomerOrder", refSelect.value, forceAmount);
      }
      if (typeSelect.value === "DebtPayment") {
        direction.value = "IN";
        setVisible(customerWrap, true);
        refSelect.value = customerSelect?.value || "";
        setAmountAndPhone("DebtPayment", customerSelect?.value, forceAmount);
      }
      if (typeSelect.value === "SupplierPayable") {
        direction.value = "OUT";
        setVisible(payableWrap, true);
        if (payableRef) refSelect.value = payableRef.value;
        setAmountAndPhone("SupplierPayable", payableRef?.value, forceAmount);
      }
      if (typeSelect.value === "DriverExpense") {
        direction.value = "OUT";
        setVisible(expenseWrap, true);
        if (expenseRef) refSelect.value = expenseRef.value;
        setAmountAndPhone("DriverExpense", expenseRef?.value, forceAmount);
      }
      if (typeSelect.value === "EmployeeSalary") {
        direction.value = "OUT";
        setVisible(salaryWrap, true);
        const salaryEmployeeId = salaryWrap?.querySelector("select")?.value || "";
        refSelect.value = salaryEmployeeId;
        setAmountAndPhone("EmployeeSalary", salaryEmployeeId, forceAmount);
      }
    };

    customerSelect && customerSelect.addEventListener("change", () => applyType(true));
    refSelect && refSelect.addEventListener("change", () => applyType(true));
    payableRef && payableRef.addEventListener("change", () => { if (refSelect) refSelect.value = payableRef.value; applyType(true); });
    expenseRef && expenseRef.addEventListener("change", () => { if (refSelect) refSelect.value = expenseRef.value; applyType(true); });
    salaryWrap?.querySelector("select")?.addEventListener("change", () => applyType(true));
    typeSelect && typeSelect.addEventListener("change", () => applyType(true));
    applyType(true);
  };
  setupPaymentDynamicForm();

  const setupMobileMoneyPhoneFields = () => {
    document.querySelectorAll("form").forEach((form) => {
      const methodSelects = form.querySelectorAll("select[name$='payment_method_id']");
      if (!methodSelects.length) return;
      const phoneWraps = form.querySelectorAll(".js-evc-plus-phone-wrap");
      const phoneInputs = form.querySelectorAll("[data-evc-plus-phone='1']");
      const phoneMapNode = form.querySelector(".js-evc-plus-phone-map");
      let phoneMap = {};
      try { phoneMap = JSON.parse(phoneMapNode?.value || "{}"); } catch (_) { phoneMap = {}; }
      const phoneRefName = phoneMapNode?.dataset.refName || "";
      const phoneRefSelect = phoneRefName ? form.querySelector(`[name='${phoneRefName}']`) : null;
      const accountFields = form.querySelectorAll("select[name$='company_account_id'], input[name$='company_account_id']");
      const directionField = form.querySelector("input[name='direction'], select[name='direction']");
      if (!phoneWraps.length && !phoneInputs.length && !accountFields.length) return;
      phoneInputs.forEach((input) => {
        input.setAttribute("autocomplete", "off");
        input.addEventListener("input", () => {
          input.dataset.userEdited = "1";
        });
      });

      const isMobileMoney = () => Array.from(methodSelects).some((select) => {
        const text = (select.selectedOptions[0]?.textContent || "").trim().toLowerCase();
        return text === "evc-plus" || text === "mobile-money";
      });
      const isMobileMoneyInScope = (element) => {
        const scope = element.closest(".payment-panel") || form;
        const scopedMethods = scope.querySelectorAll("select[name$='payment_method_id']");
        const selects = scopedMethods.length ? scopedMethods : methodSelects;
        return Array.from(selects).some((select) => {
          const text = (select.selectedOptions[0]?.textContent || "").trim().toLowerCase();
          return text === "evc-plus" || text === "mobile-money";
        });
      };
      const paymentAmountInput = () => form.querySelector(
        "input[name='paid_amount'], input[name='purchase_additional_payment'], input[name='amount'], input[name='supplier_amount'], input[name='customer_amount']"
      );

      const apply = () => {
        phoneWraps.forEach((wrap) => {
          const active = isMobileMoneyInScope(wrap);
          wrap.style.display = active ? "" : "none";
          wrap.querySelectorAll("[data-evc-plus-phone='1']").forEach((input) => {
            const optionalPhone = input.dataset.evcPlusOptional === "1";
            input.required = active && !optionalPhone;
            if (active && input.dataset.noPhoneAutofill === "1" && input.dataset.userEdited !== "1") {
              input.value = "";
            } else if (active && !optionalPhone && !input.value) {
              const mappedPhone = phoneRefSelect ? (phoneMap[String(phoneRefSelect.value || "")] || "") : "";
              input.value = mappedPhone || input.dataset.defaultPhone || "";
            }
            if (active && optionalPhone && input.dataset.userEdited !== "1") {
              input.value = "";
            }
            if (!active) input.setCustomValidity("");
          });
        });
        phoneInputs.forEach((input) => {
          const active = isMobileMoneyInScope(input);
          const optionalPhone = input.dataset.evcPlusOptional === "1";
          input.required = active && !optionalPhone;
          if (active && input.dataset.noPhoneAutofill === "1" && input.dataset.userEdited !== "1") {
            input.value = "";
          } else if (active && !optionalPhone && !input.value) {
            const mappedPhone = phoneRefSelect ? (phoneMap[String(phoneRefSelect.value || "")] || "") : "";
            input.value = mappedPhone || input.dataset.defaultPhone || "";
          }
          if (active && optionalPhone && input.dataset.userEdited !== "1") {
            input.value = "";
          }
          if (!active) input.setCustomValidity("");
        });
        accountFields.forEach((accountField) => {
          const active = isMobileMoneyInScope(accountField);
          const wrap = accountField.closest(".ui-field");
          if (!wrap) return;
          wrap.style.display = active ? "none" : "";
          accountField.disabled = active;
          if (active) accountField.value = "";
        });
        const amountInput = paymentAmountInput();
        if (amountInput) {
          const active = isMobileMoney();
          const amount = parseFloat(String(amountInput.value || "0").replace(/,/g, ""));
          if (active && (!Number.isFinite(amount) || amount <= 0)) {
            amountInput.setCustomValidity("EVC-Plus selected: amount must be greater than 0.");
          } else {
            amountInput.setCustomValidity("");
          }
        }
      };

      methodSelects.forEach((select) => select.addEventListener("change", apply));
      if (phoneRefSelect) phoneRefSelect.addEventListener("change", apply);
      const amountInput = paymentAmountInput();
      if (amountInput) {
        amountInput.addEventListener("input", apply);
        amountInput.addEventListener("change", apply);
      }
      form.addEventListener("submit", (event) => {
        apply();
        if (!form.checkValidity()) {
          event.preventDefault();
          form.reportValidity();
          return;
        }
        if (!isMobileMoney()) return;
        ensureApiLoadingDialog().classList.add("show");
      });
      apply();
    });
  };
  setupMobileMoneyPhoneFields();

  const openModal = (id) => {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.add("show");
  };
  const closeModal = (modal) => modal && modal.classList.remove("show");

  document.querySelectorAll("[data-open-modal]").forEach((btn) => {
    btn.addEventListener("click", () => openModal(btn.getAttribute("data-open-modal")));
  });
  document.querySelectorAll("[data-close-modal]").forEach((btn) => {
    btn.addEventListener("click", () => closeModal(btn.closest(".modal-backdrop")));
  });
  document.querySelectorAll(".modal-backdrop").forEach((modal) => {
    modal.addEventListener("click", (e) => {
      if (e.target !== modal) return;
      if (modal.dataset.staticBackdrop === "1") return;
      closeModal(modal);
    });
  });

  const makeActionCardsDialog = () => {
    const cards = document.querySelectorAll(".card");
    cards.forEach((card) => {
      if (card.dataset.dialogized === "1") return;
      const heading = card.querySelector("h3");
      const title = (heading ? heading.textContent : "").trim().toLowerCase();
      const hasUpdateForm = !!card.querySelector("form [name^='update_']");
      const isDetails = title.includes("details");
      const isEdit = title.startsWith("edit ");
      if (!hasUpdateForm && !isDetails && !isEdit) return;

      const backdrop = document.createElement("div");
      backdrop.className = "modal-backdrop show";
      const modal = document.createElement("div");
      modal.className = "modal-card";
      if (isDetails) modal.classList.add("detail-view-modal");
      if (isEdit || hasUpdateForm) modal.classList.add("edit-view-modal");

      const head = document.createElement("div");
      head.className = "modal-head";
      const h = document.createElement("h3");
      h.textContent = heading ? heading.textContent : "Details";
      const closeBtn = document.createElement("button");
      closeBtn.type = "button";
      closeBtn.className = "modal-close-btn";
      closeBtn.textContent = "x";
      closeBtn.addEventListener("click", () => {
        window.location.href = window.location.pathname;
      });
      head.appendChild(h);
      head.appendChild(closeBtn);

      if (heading) heading.remove();
      modal.appendChild(head);
      modal.appendChild(card);
      backdrop.appendChild(modal);
      card.dataset.dialogized = "1";
      card.classList.remove("card");
      document.body.appendChild(backdrop);
    });
  };
  makeActionCardsDialog();

  const createDeleteDialog = () => {
    if (document.getElementById("deleteConfirmModal")) return;
    const backdrop = document.createElement("div");
    backdrop.id = "deleteConfirmModal";
    backdrop.className = "modal-backdrop";
    backdrop.innerHTML = `
      <div class="modal-card delete-modal-card">
        <div class="modal-head">
          <h3>Delete Record</h3>
          <button class="modal-close-btn" type="button" data-close-delete>x</button>
        </div>
        <p>Ma hubtaa inaad tirtirayso record-kan?</p>
        <div class="delete-record-preview" id="deleteRecordPreview">Record selected</div>
        <div class="confirm-actions">
          <button type="button" class="ui-btn danger-btn" id="deleteConfirmYes">Delete</button>
          <button type="button" class="ui-btn secondary-btn" data-close-delete>Cancel</button>
        </div>
      </div>
    `;
    document.body.appendChild(backdrop);
  };
  createDeleteDialog();

  let pendingDeleteUrl = "";
  const deleteModal = document.getElementById("deleteConfirmModal");
  const deletePreview = document.getElementById("deleteRecordPreview");
  const getDeleteLabel = (el) => {
    const explicit = el.getAttribute("data-delete-label") || el.getAttribute("aria-label");
    if (explicit) return explicit.replace(/^delete\s*/i, "").trim();
    const row = el.closest("tr");
    if (row) {
      const cells = Array.from(row.querySelectorAll("td"))
        .map((cell) => cell.textContent.replace(/\s+/g, " ").trim())
        .filter(Boolean);
      if (cells.length) return cells.slice(0, Math.min(3, cells.length)).join(" | ");
    }
    const card = el.closest(".card, .summary-card, .mini-item");
    if (card) {
      const text = card.textContent.replace(/\s+/g, " ").trim();
      if (text) return text.slice(0, 120);
    }
    return "Record selected";
  };
  const closeDelete = () => {
    pendingDeleteUrl = "";
    if (deletePreview) deletePreview.textContent = "Record selected";
    if (deleteModal) deleteModal.classList.remove("show");
  };
  document.querySelectorAll(".action-btn.delete, .action-btn-styled.delete").forEach((el) => {
    el.removeAttribute("onclick");
    el.addEventListener("click", (e) => {
      e.preventDefault();
      pendingDeleteUrl = el.getAttribute("href") || "";
      if (deletePreview) deletePreview.textContent = getDeleteLabel(el);
      if (deleteModal) deleteModal.classList.add("show");
    });
  });
  if (deleteModal) {
    deleteModal.addEventListener("click", (e) => {
      if (e.target === deleteModal) closeDelete();
    });
    deleteModal.querySelectorAll("[data-close-delete]").forEach((btn) => {
      btn.addEventListener("click", closeDelete);
    });
    const confirmBtn = document.getElementById("deleteConfirmYes");
    if (confirmBtn) {
      confirmBtn.addEventListener("click", () => {
        if (pendingDeleteUrl) window.location.href = pendingDeleteUrl;
      });
    }
  }

  const toastRoot = document.getElementById("toastRoot");
  const showToast = (message, type = "success") => {
    if (!toastRoot) return;
    const el = document.createElement("div");
    el.className = "toast " + type;
    el.textContent = message;
    toastRoot.appendChild(el);
    setTimeout(() => {
      el.remove();
    }, 3000);
  };

  const serverFlash = document.getElementById("serverFlash");
  if (serverFlash) {
    showToast(serverFlash.dataset.message || "", serverFlash.dataset.type || "success");
  }

  document.querySelectorAll("[data-toast]").forEach((el) => {
    el.addEventListener("click", (e) => {
      e.preventDefault();
      showToast(el.getAttribute("data-toast"), "success");
    });
  });

  const drawLineChart = (ctx, w, h, labels, data, color = "#0ea5e9") => {
    const pad = 34;
    const max = Math.max(...data, 10);
    const chartW = w - pad - 16;
    const chartH = h - pad - 24;
    ctx.clearRect(0, 0, w, h);
    ctx.strokeStyle = "#8aa2be";
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(pad, h - pad);
    ctx.lineTo(w - 10, h - pad);
    ctx.moveTo(pad, h - pad);
    ctx.lineTo(pad, 10);
    ctx.stroke();
    if (data.length < 2) return;
    ctx.strokeStyle = color;
    ctx.lineWidth = 2.4;
    ctx.beginPath();
    data.forEach((v, i) => {
      const x = pad + (i * chartW) / (data.length - 1);
      const y = (h - pad) - ((v / max) * chartH);
      if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
    });
    ctx.stroke();
    data.forEach((v, i) => {
      const x = pad + (i * chartW) / (data.length - 1);
      const y = (h - pad) - ((v / max) * chartH);
      ctx.fillStyle = color;
      ctx.beginPath();
      ctx.arc(x, y, 3.5, 0, Math.PI * 2);
      ctx.fill();
      ctx.fillStyle = "#7a8ea5";
      ctx.font = "11px Arial";
      ctx.fillText(labels[i] || "", x - 10, h - 12);
    });
  };

  const drawBarChart = (ctx, w, h, labels, values, series) => {
    const pad = 34;
    const chartW = w - pad - 16;
    const chartH = h - pad - 24;
    const multi = Array.isArray(series) && series.length > 0;
    const allValues = multi
      ? series.flatMap((s) => (Array.isArray(s.values) ? s.values : []))
      : values;
    const max = Math.max(...allValues, 10);
    ctx.clearRect(0, 0, w, h);
    ctx.strokeStyle = "#8aa2be";
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(pad, h - pad);
    ctx.lineTo(w - 10, h - pad);
    ctx.moveTo(pad, h - pad);
    ctx.lineTo(pad, 10);
    ctx.stroke();
    if (!labels.length) return;
    const groupW = chartW / labels.length;
    if (multi) {
      const barW = Math.max(8, (groupW - 12) / series.length);
      labels.forEach((label, i) => {
        series.forEach((s, j) => {
          const v = Number((s.values || [])[i] || 0);
          const x = pad + (i * groupW) + 6 + (j * barW);
          const y = (h - pad) - ((v / max) * chartH);
          const bh = (h - pad) - y;
          ctx.fillStyle = s.color || "#0ea5e9";
          ctx.fillRect(x, y, barW - 2, bh);
        });
        ctx.fillStyle = "#7a8ea5";
        ctx.font = "11px Arial";
        ctx.fillText(label || "", pad + (i * groupW) + 4, h - 12);
      });
    } else {
      const barW = Math.max(12, groupW - 10);
      values.forEach((v, i) => {
        const x = pad + (i * groupW) + 5;
        const y = (h - pad) - ((v / max) * chartH);
        const bh = (h - pad) - y;
        ctx.fillStyle = "#0ea5e9";
        ctx.fillRect(x, y, barW, bh);
        ctx.fillStyle = "#7a8ea5";
        ctx.font = "11px Arial";
        ctx.fillText(labels[i] || "", x, h - 12);
      });
    }
  };

  const drawDoughnutChart = (ctx, w, h, labels, values, canvas) => {
    const total = values.reduce((s, v) => s + Number(v || 0), 0);
    const colors = ["#0ea5e9", "#22c55e", "#f59e0b", "#ef4444", "#8b5cf6", "#14b8a6", "#64748b"];
    const cx = Math.floor(w / 2);
    const cy = Math.floor(h / 2) - 4;
    const radius = Math.min(w, h) * 0.28;
    const inner = radius * 0.58;
    ctx.clearRect(0, 0, w, h);
    if (total <= 0) {
      ctx.fillStyle = "#94a3b8";
      ctx.font = "13px Arial";
      ctx.fillText("No data", cx - 22, cy);
      return;
    }
    let start = -Math.PI / 2;
    values.forEach((raw, i) => {
      const value = Number(raw || 0);
      if (value <= 0) return;
      const slice = (value / total) * Math.PI * 2;
      ctx.beginPath();
      ctx.moveTo(cx, cy);
      ctx.arc(cx, cy, radius, start, start + slice);
      ctx.closePath();
      ctx.fillStyle = colors[i % colors.length];
      ctx.fill();
      start += slice;
    });
    ctx.globalCompositeOperation = "destination-out";
    ctx.beginPath();
    ctx.arc(cx, cy, inner, 0, Math.PI * 2);
    ctx.fill();
    ctx.globalCompositeOperation = "source-over";
    ctx.fillStyle = "#7a8ea5";
    ctx.font = "bold 13px Arial";
    ctx.fillText(String(total), cx - 10, cy + 4);

    const chartWrap = canvas.parentElement;
    let legend = chartWrap.nextElementSibling && chartWrap.nextElementSibling.classList.contains("chart-legend")
      ? chartWrap.nextElementSibling
      : null;
    if (!legend) {
      legend = document.createElement("div");
      legend.className = "chart-legend";
      chartWrap.insertAdjacentElement("afterend", legend);
    }
    legend.innerHTML = "";
    labels.forEach((label, i) => {
      const item = document.createElement("span");
      item.className = "chart-legend-item";
      const sw = document.createElement("span");
      sw.className = "chart-legend-swatch";
      sw.style.background = colors[i % colors.length];
      const txt = document.createElement("span");
      txt.textContent = `${label}: ${values[i] || 0}`;
      item.appendChild(sw);
      item.appendChild(txt);
      legend.appendChild(item);
    });
  };

  const chartNodes = Array.from(document.querySelectorAll("canvas.dash-chart, #ordersChart"));
  const renderChart = (chart) => {
    const labels = JSON.parse(chart.dataset.labels || "[]");
    const values = JSON.parse(chart.dataset.values || "[]");
    const series = JSON.parse(chart.dataset.series || "[]");
    const type = chart.dataset.chartType || "line";
    const ctx = chart.getContext("2d");
    if (!ctx) return;
    const wrap = chart.closest(".chart-wrap");
    const cssWidth = Math.max(260, Math.floor((wrap?.clientWidth || chart.clientWidth || 760) - 2));
    const cssHeight = Math.max(180, Math.floor((wrap?.clientHeight || chart.clientHeight || 280) - 2));
    const dpr = Math.max(1, Math.floor(window.devicePixelRatio || 1));
    chart.width = cssWidth * dpr;
    chart.height = cssHeight * dpr;
    chart.style.width = `${cssWidth}px`;
    chart.style.height = `${cssHeight}px`;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    if (type === "doughnut") {
      drawDoughnutChart(ctx, cssWidth, cssHeight, labels, values, chart);
    } else if (type === "bar") {
      drawBarChart(ctx, cssWidth, cssHeight, labels, values, series);
    } else {
      drawLineChart(ctx, cssWidth, cssHeight, labels, values);
    }
  };
  chartNodes.forEach(renderChart);
  let chartResizeTimer = null;
  window.addEventListener("resize", () => {
    if (chartResizeTimer) window.clearTimeout(chartResizeTimer);
    chartResizeTimer = window.setTimeout(() => {
      chartNodes.forEach(renderChart);
    }, 120);
  });

  const normalizePageLayout = () => {
    const main = document.querySelector(".main");
    if (!main) return;
    const topbar = main.querySelector(":scope > .topbar");
    const serverFlash = main.querySelector(":scope > #serverFlash");
    const summary = main.querySelector(":scope > .summary-grid");
    const actions = main.querySelector(":scope > .page-actions");
    const directCards = Array.from(main.querySelectorAll(":scope > .card"));

    const filterCard = directCards.find((card) => {
      const form = card.querySelector("form");
      if (!form) return false;
      return !!(
        form.querySelector("select[name='status']") ||
        form.querySelector("input[name='search']") ||
        form.querySelector("input[name='from']")
      );
    });
    const reserved = new Set([topbar, serverFlash, summary, filterCard, actions]);
    const others = Array.from(main.children).filter((el) => !reserved.has(el));

    // Rebuild exact order:
    // topbar -> flash -> summary -> filter/status -> action btn -> tables/cards kale (last)
    if (topbar) main.appendChild(topbar);
    if (serverFlash) main.appendChild(serverFlash);
    if (summary) main.appendChild(summary);
    if (filterCard) main.appendChild(filterCard);
    if (actions) main.appendChild(actions);
    others.forEach((el) => main.appendChild(el));
  };
  normalizePageLayout();

  document.querySelectorAll(".password-toggle").forEach((btn) => {
    btn.addEventListener("click", () => {
      const targetId = btn.getAttribute("data-target");
      // Marka hore isku day inaa hesho input ay isku meel (wrap) ku jiraan
      const wrap = btn.closest(".ui-password-wrap");
      let input = wrap ? wrap.querySelector('input') : null;
      
      // Haddii aan la helin, isticmaal ID-ga sidii hore
      if (!input) input = document.getElementById(targetId);
      
      if (!input) return;
      
      if (input.type === "password") {
        input.type = "text";
        btn.textContent = "Hide";
      } else {
        input.type = "password";
        btn.textContent = "Show";
      }
    });
  });
  const setupRegionDistrictDropdowns = () => {
    const districtsMapNode = document.getElementById("districtsMap");
    if (!districtsMapNode) return;

    let districtsByRegion = {};
    try {
      districtsByRegion = JSON.parse(districtsMapNode.textContent || "{}");
    } catch (_) {
      districtsByRegion = {};
    }

    const updateDistrictDropdown = (regionSelect) => {
      const targetId = regionSelect.getAttribute("data-target");
      if (!targetId) return;
      
      const districtSelect = document.getElementById(targetId);
      if (!districtSelect) return;

      const regionId = String(regionSelect.value || "").trim();
      const selectedDistrictId = String(districtSelect.getAttribute("data-selected") || "");
      
      districtSelect.innerHTML = "";
      
      if (regionId && districtsByRegion[regionId]) {
        const districts = districtsByRegion[regionId];
        
        const defOpt = document.createElement("option");
        defOpt.value = "";
        defOpt.textContent = "Select District";
        districtSelect.appendChild(defOpt);
        
        districts.forEach((d) => {
          const opt = document.createElement("option");
          opt.value = d.district_id;
          opt.textContent = d.district_name;
          if (String(d.district_id) === selectedDistrictId) {
            opt.selected = true;
          }
          districtSelect.appendChild(opt);
        });
      } else {
        const defOpt = document.createElement("option");
        defOpt.value = "";
        defOpt.textContent = regionId ? "No Districts Found" : "Select Region First";
        districtSelect.appendChild(defOpt);
      }
    };

    // Listen for changes globally
    document.addEventListener("change", (e) => {
      if (e.target && e.target.classList.contains("region-select")) {
        updateDistrictDropdown(e.target);
      }
    });

    // Initial sync
    document.querySelectorAll(".region-select").forEach(updateDistrictDropdown);
  };
  setupRegionDistrictDropdowns();

  const setupNumericValidation = () => {
    const numericInputs = document.querySelectorAll('input[type="number"], .js-numeric-only');
    numericInputs.forEach(input => {
      input.addEventListener('input', function(e) {
        let val = e.target.value;
        // Ensure it's not less than 1 if it's a required positive number
        if (this.hasAttribute('min') && parseFloat(val) < parseFloat(this.getAttribute('min'))) {
          // Optional: visually warn or auto-correct
          // e.target.value = this.getAttribute('min');
        }
      });
      
      input.addEventListener('change', function(e) {
        if (this.hasAttribute('min')) {
          const min = parseFloat(this.getAttribute('min'));
          if (parseFloat(this.value) < min) {
            this.value = min;
            showToast("Value cannot be less than " + min, "warning");
          }
        }
      });
    });
  };
  setupNumericValidation();
});

/**
 * Password Visibility Toggle
 */
window.togglePassword = function(btn) {
  const input = btn.previousElementSibling;
  const icon = btn.querySelector('i');
  if (input.type === 'password') {
    input.type = 'text';
    icon.classList.replace('fi-rr-eye', 'fi-rr-eye-crossed');
  } else {
    input.type = 'password';
    icon.classList.replace('fi-rr-eye-crossed', 'fi-rr-eye');
  }
};




