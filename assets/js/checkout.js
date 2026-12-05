let currentProductPrice = 0;

function openCheckoutModal(id, title, price) {
    currentProductPrice = parseFloat(price) || 0;
    document.getElementById('modalProductId').value = id;
    document.getElementById('modalProductTitle').innerText = 'Inquire: ' + title;
    document.getElementById('modalQuantity').value = 1;
    
    const alertBox = document.getElementById('modalAlert');
    alertBox.classList.add('hidden');
    
    updateTotal();
    
    const modal = document.getElementById('checkoutModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeCheckoutModal() {
    const modal = document.getElementById('checkoutModal');
    modal.classList.remove('flex');
    modal.classList.add('hidden');
}

function updateTotal() {
    const qty = parseInt(document.getElementById('modalQuantity').value, 10) || 1;
    const total = qty * currentProductPrice;
    document.getElementById('modalTotalDisplay').innerText = '$' + total.toFixed(2);
}

async function submitOrder(event) {
    event.preventDefault();
    const form = document.getElementById('checkoutForm');
    const formData = new FormData(form);
    const alertBox = document.getElementById('modalAlert');
    const submitBtn = document.getElementById('submitOrderBtn');

    submitBtn.disabled = true;
    submitBtn.innerText = 'Submitting...';

    try {
        const response = await fetch('process_order.php', {
            method: 'POST',
            body: formData
        });
        const result = await response.json();

        alertBox.classList.remove('hidden');
        if (result.status === 'success') {
            alertBox.className = 'mb-4 p-3 rounded-lg text-xs font-medium bg-green-100 text-green-800';
            alertBox.innerText = result.message;
            form.reset();
            setTimeout(closeCheckoutModal, 3000);
        } else {
            alertBox.className = 'mb-4 p-3 rounded-lg text-xs font-medium bg-red-100 text-red-800';
            alertBox.innerText = result.message;
        }
    } catch (err) {
        alertBox.classList.remove('hidden');
        alertBox.className = 'mb-4 p-3 rounded-lg text-xs font-medium bg-red-100 text-red-800';
        alertBox.innerText = 'Network error occurred. Please try again.';
    } finally {
        submitBtn.disabled = false;
        submitBtn.innerText = 'Submit Inquiry Order';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('checkoutModal');
    if (modal) {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) {
                closeCheckoutModal();
            }
        });
    }
});
