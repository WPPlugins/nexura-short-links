function addRoutingRule() {
	const container = document.getElementById( 'nsl-routing-rules' );
	if ( ! container) {
		return;
	}
	const html                 = `
		<div style="display: flex; gap: 10px; margin-bottom: 10px; align-items: center;">
			<select name="routing_type[]" class="nsl-input" style="width: 120px;">
				<option value="country">Country</option>
				<option value="device">Device</option>
			</select>
			<input type="text" name="routing_value[]" placeholder="US, Mobile, etc." class="nsl-input" style="width: 150px;" required>
			<input type="url" name="routing_url[]" placeholder="https://..." class="nsl-input" style="flex: 1;" required>
			<button type="button" class="nexura-btn" style="color: red; border: 1px solid red; background: transparent;" onclick="this.parentElement.remove()">X</button>
		</div>
	`;
	container.insertAdjacentHTML( 'beforeend', html );
}

function addRoutingRuleEdit() {
	const container = document.getElementById( 'nsl-routing-rules-edit' );
	if ( ! container) {
		return;
	}
	const html                 = `
		<div style="display: flex; gap: 10px; margin-bottom: 10px; align-items: center;">
			<select name="routing_type[]" class="nsl-input" style="width: 120px;">
				<option value="country">Country</option>
				<option value="device">Device</option>
			</select>
			<input type="text" name="routing_value[]" placeholder="US, Mobile, etc." class="nsl-input" style="width: 150px;" required>
			<input type="url" name="routing_url[]" placeholder="https://..." class="nsl-input" style="flex: 1;" required>
			<button type="button" class="nexura-btn" style="color: red; border: 1px solid red; background: transparent;" onclick="this.parentElement.remove()">X</button>
		</div>
	`;
	container.insertAdjacentHTML( 'beforeend', html );
}

jQuery( document ).ready(
	function ($) {
		if ($( '#nsl-clicks-details-table' ).length > 0) {
			$( '#nsl-clicks-details-table' ).DataTable(
				{
					"pageLength": 10,
					"lengthMenu": [[10, 25, 50, 100, -1], [10, 25, 50, 100, "All"]],
					"language": {
						"search": "Search:",
						"lengthMenu": "Show _MENU_ entries"
					},
					"order": [[5, "desc"]]
				}
			);
		}
	}
);
