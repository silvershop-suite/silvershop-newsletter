<%-- The body of the email, shared by ConfirmEmail.ss (core's email shell) and ConfirmEmailStandalone.ss. --%>
<p><%t SilverShop\Newsletter.ConfirmGreeting "Thanks for signing up for our newsletter." %></p>
<p><%t SilverShop\Newsletter.ConfirmInstruction "Please confirm your subscription by clicking the button below." %></p>
<p style="margin:22px 0;"><a class="silvershop-email__btn" href="$ConfirmLink"><%t SilverShop\Newsletter.ConfirmButton "Confirm my subscription" %></a></p>
<p class="silvershop-email__muted" style="font-size:12px;color:#888888;">
    <%t SilverShop\Newsletter.ConfirmFallback "If the button doesn't work, copy this link into your browser:" %><br>
    <a href="$ConfirmLink">$ConfirmLink</a>
</p>
<p class="silvershop-email__muted" style="font-size:12px;color:#888888;">
    <%t SilverShop\Newsletter.ConfirmIgnore "If you didn't request this, you can safely ignore this email, or" %>
    <a href="$UnsubscribeLink"><%t SilverShop\Newsletter.Unsubscribe "unsubscribe" %></a>.
</p>
